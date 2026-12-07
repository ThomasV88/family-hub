<?php

use App\Api\ApiScopes;
use App\Api\Tokens\ApiClientProvisioner;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Passport;
use League\OAuth2\Server\Exception\OAuthServerException;
use Tests\Support\PassportKeys;

/*
| Executable proof of the Passport behaviours phase 17 depends on (plan 17-01). Stays in the suite as a
| regression guard for Passport upgrades. Never uses Passport::actingAs: real tokens, real guard.
*/

beforeEach(function () {
    app(ApiClientProvisioner::class)->ensure();
    Route::middleware('auth:api')->get('/__spike/me', fn () => response()->json(['id' => auth('api')->id()]));
});

function jwtPayload(string $jwt): array
{
    $part = explode('.', $jwt)[1];

    return json_decode(base64_decode(strtr($part, '-_', '+/')), true);
}

test('the ensure-client command is idempotent and prints no secret', function () {
    Artisan::call('api:ensure-client');
    Artisan::call('api:ensure-client');
    $out = Artisan::output();

    $personal = DB::table('oauth_clients')->get()->filter(fn ($c) => str_contains((string) $c->grant_types, 'personal_access'));
    expect($personal)->toHaveCount(1)
        ->and($personal->first()->provider)->toBe('users')
        ->and($out)->toContain($personal->first()->id)->not->toContain((string) $personal->first()->secret);
});

test("Passport's own routes are never registered", function () {
    $routes = collect(Route::getRoutes()->getRoutes());
    $forbidden = ['oauth/clients', 'oauth/scopes', 'oauth/personal-access-tokens', 'oauth/tokens', 'oauth/token/refresh', 'oauth/device', 'oauth/device/code', 'oauth/device/authorize'];

    expect($routes->map->getName()->filter(fn ($n) => is_string($n) && str_starts_with($n, 'passport.')))->toBeEmpty()
        ->and($routes->map->uri()->filter(fn ($u) => in_array(preg_replace('#/\{[^}]+\}#', '', $u), $forbidden, true)))->toBeEmpty();
});

test('the app boots and answers /up when the key directory is empty', function () {
    $dir = sys_get_temp_dir().'/fh-empty-keys-'.bin2hex(random_bytes(4));
    mkdir($dir);
    config(['api.keys_path' => $dir]);
    Passport::loadKeysFrom($dir);

    $this->get('/up')->assertOk();

    rmdir($dir);
    Passport::loadKeysFrom(PassportKeys::directory());
});

test('a per-token lifetime sets the JWT exp and the row expiry, and the next mint gets the default again', function () {
    $user = User::factory()->create();

    Passport::personalAccessTokensExpireIn(CarbonInterval::days(90));
    try {
        $result = $user->createToken('t90', ['todo:read']);
    } finally {
        Passport::personalAccessTokensExpireIn(CarbonInterval::days((int) config('api.personal_default_days')));
    }

    $exp = jwtPayload($result->accessToken)['exp'];
    expect($exp)->toBeGreaterThan(now()->addDays(90)->timestamp - 120)->toBeLessThan(now()->addDays(90)->timestamp + 120);

    $row = DB::table('oauth_access_tokens')->where('id', $result->accessTokenId)->first();
    expect(Carbon::parse($row->expires_at)->timestamp)->toBeGreaterThan(now()->addDays(90)->timestamp - 120)->toBeLessThan(now()->addDays(90)->timestamp + 120);

    $next = $user->createToken('tdefault', ['todo:read']);
    $nextExp = jwtPayload($next->accessToken)['exp'];
    $days = (int) config('api.personal_default_days');
    expect($nextExp)->toBeGreaterThan(now()->addDays($days)->timestamp - 120)->toBeLessThan(now()->addDays($days)->timestamp + 120);
});

test('a twenty year lifetime is representable for the unlimited case', function () {
    $user = User::factory()->create();

    Passport::personalAccessTokensExpireIn(CarbonInterval::years(20));
    try {
        $result = $user->createToken('unlimited', ['todo:read']);
    } finally {
        Passport::personalAccessTokensExpireIn(CarbonInterval::days((int) config('api.personal_default_days')));
    }

    expect(jwtPayload($result->accessToken)['exp'])->toBeGreaterThan(now()->addYears(19)->timestamp);
});

test('an unregistered scope cannot be minted: Passport refuses it (it is not silently dropped)', function () {
    $user = User::factory()->create();

    // Differs from research A4 (assumed silent filtering): the league server rejects an unknown scope outright.
    expect(fn () => $user->createToken('t', ['todo:read', 'todo:raed']))->toThrow(OAuthServerException::class);
    expect(DB::table('oauth_access_tokens')->count())->toBe(0);

    $result = $user->createToken('t', ['todo:read']);
    $stored = json_decode(DB::table('oauth_access_tokens')->where('id', $result->accessTokenId)->value('scopes'), true);

    expect($stored)->toBe(['todo:read'])->and(jwtPayload($result->accessToken)['scopes'])->toBe(['todo:read']);
});

test('a bearer token authenticates and a revoked token is refused on the next request', function () {
    $user = User::factory()->create();
    $result = $user->createToken('t', ['todo:read']);
    $headers = ['Authorization' => 'Bearer '.$result->accessToken, 'Accept' => 'application/json'];

    $this->withHeaders($headers)->getJson('/__spike/me')->assertOk()->assertJson(['id' => $user->id]);

    $result->getToken()->revoke();
    // A fresh guard resolution, as in the next HTTP request.
    app('auth')->forgetGuards();

    $this->withHeaders($headers)->getJson('/__spike/me')->assertUnauthorized();
});

test('a web session without a bearer header never authenticates through the api guard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/__spike/me')->assertUnauthorized();
});

test('a forged laravel_token cookie never authenticates through the api guard', function () {
    $user = User::factory()->create();

    $this->withUnencryptedCookie('laravel_token', 'forged.jwt.value')->getJson('/__spike/me')->assertUnauthorized();
    $this->actingAs($user)->withUnencryptedCookie('laravel_token', 'forged.jwt.value')->getJson('/__spike/me')->assertUnauthorized();
});

test('a disabled user still authenticates through the bare guard (17-07 adds the canSignIn check)', function () {
    $user = User::factory()->create(['sign_in_disabled' => true]);
    $result = $user->createToken('t', ['todo:read']);

    expect($user->fresh()->canSignIn())->toBeFalse();
    $this->withHeaders(['Authorization' => 'Bearer '.$result->accessToken])->getJson('/__spike/me')->assertOk();
});

test('the private key passes Passport permission validation as the container user', function () {
    $user = User::factory()->create();

    expect(Passport::$validateKeyPermissions)->toBeTrue();
    expect(fn () => $user->createToken('t', ['todo:read']))->not->toThrow(Throwable::class);
    expect(decoct(fileperms(PassportKeys::directory().'/oauth-private.key') & 0777))->toBe('600');
});

test('the scope vocabulary registered with Passport is the ApiScopes one', function () {
    expect(Passport::scopeIds())->toBe(array_keys(ApiScopes::passportScopes()));
});
