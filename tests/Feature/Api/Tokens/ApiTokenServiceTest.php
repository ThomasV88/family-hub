<?php

use App\Api\ApiScopes;
use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\IssuedToken;
use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;
use Tests\Support\ApiActor;
use Tests\Support\Roles;

beforeEach(function () {
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
    $this->service = app(ApiTokenService::class);
});

function jwtExp(string $jwt): int
{
    return json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true)['exp'];
}

function nothingWritten(): void
{
    expect(ApiGrant::count())->toBe(0)->and(DB::table('oauth_access_tokens')->count())->toBe(0);
}

test('an admin creates a token with exactly the requested scopes and a 90 day lifetime', function () {
    $admin = User::factory()->admin()->create();

    $issued = $this->service->create($admin, 'Home script', ['todo:read', 'todo:write'], Lifetime::D90);

    $grant = $issued->grant->fresh();
    expect($issued)->toBeInstanceOf(IssuedToken::class)
        ->and($grant->scopes)->toBe(['todo:read', 'todo:write'])
        ->and($grant->user_id)->toBe($admin->id)->and($grant->created_by_id)->toBe($admin->id)
        ->and($grant->expires_at->timestamp)->toBeBetween(now()->addDays(90)->timestamp - 120, now()->addDays(90)->timestamp + 120)
        ->and(jwtExp($issued->plainText))->toBeBetween($grant->expires_at->timestamp - 120, $grant->expires_at->timestamp + 120);
    $row = DB::table('oauth_access_tokens')->where('id', $grant->token_id)->first();
    expect($row)->not->toBeNull()->and(json_decode($row->scopes, true))->toBe(['todo:read', 'todo:write']);
});

test('the plaintext token is stored nowhere and hidden from dumps', function () {
    $admin = User::factory()->admin()->create();
    $issued = $this->service->create($admin, 'x', ['todo:read'], Lifetime::D30);

    $needle = substr($issued->plainText, 20, 40);
    foreach (['api_grants', 'oauth_access_tokens', 'audit_logs'] as $table) {
        expect(json_encode(DB::table($table)->get()))->not->toContain($needle);
    }
    expect(print_r($issued, true))->not->toContain($needle)->and(serialize($issued))->not->toContain($needle);
});

test('only an admin who can sign in may create, list or revoke', function (string $role) {
    $actor = Roles::make()[$role];
    $grant = ApiGrant::factory()->create(['token_id' => 'abc']);

    expect(fn () => $this->service->create($actor, 'n', ['todo:read'], Lifetime::D30))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->service->list($actor))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->service->revoke($actor, $grant))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->service->revokeAll($actor))->toThrow(AuthorizationException::class);
    expect(DB::table('oauth_access_tokens')->count())->toBe(0)->and(ApiGrant::count())->toBe(1)
        ->and($grant->fresh()->revoked_at)->toBeNull();
})->with(['parent', 'child', 'grandparent', 'guestPreset', 'noGrants']);

test('a disabled admin cannot create', function () {
    $admin = User::factory()->admin()->create(['sign_in_disabled' => true]);

    expect(fn () => $this->service->create($admin, 'n', ['todo:read'], Lifetime::D30))->toThrow(AuthorizationException::class);
    nothingWritten();
});

test('invalid input is a validation error and writes nothing', function (string $name, array $scopes) {
    $admin = User::factory()->admin()->create();

    expect(fn () => $this->service->create($admin, $name, $scopes, Lifetime::D30))->toThrow(ValidationException::class);
    nothingWritten();
})->with([
    'unknown scope' => ['n', ['bogus:read']],
    'wildcard' => ['n', ['*']],
    'empty scopes' => ['n', []],
    'delete without write' => ['n', ['todo:read', 'delete']],
    'delete alone' => ['n', ['delete']],
    'empty name' => ['  ', ['todo:read']],
    'long name' => [str_repeat('a', 61), ['todo:read']],
]);

test('the delete grant is stored only when asked for and with a write scope', function () {
    $admin = User::factory()->admin()->create();

    $with = $this->service->create($admin, 'w', ['todo:read', 'todo:write', 'delete'], Lifetime::D30);
    $without = $this->service->create($admin, 'wo', ['todo:read', 'todo:write'], Lifetime::D30);

    expect($with->grant->scopes)->toContain('delete')->and($without->grant->scopes)->not->toContain('delete');
});

test('sensitive scopes are never added implicitly', function () {
    $admin = User::factory()->admin()->create();

    $issued = $this->service->create($admin, 'n', ['todo:read'], Lifetime::D30);

    expect(array_intersect($issued->grant->scopes, ApiScopes::sensitive()))->toBe([]);
});

test('lifetimes map to days and unlimited has no expiry but a 20 year JWT', function () {
    $admin = User::factory()->admin()->create();

    foreach ([[Lifetime::D30, 30], [Lifetime::D90, 90], [Lifetime::Y1, 365]] as [$l, $days]) {
        $g = $this->service->create($admin, 'n', ['todo:read'], $l)->grant;
        expect($g->expires_at->timestamp)->toBeBetween(now()->addDays($days)->timestamp - 120, now()->addDays($days)->timestamp + 120);
    }
    $u = $this->service->create($admin, 'n', ['todo:read'], Lifetime::Unlimited);
    expect($u->grant->expires_at)->toBeNull()
        ->and(jwtExp($u->plainText))->toBeGreaterThan(now()->addYears(19)->timestamp);
});

test('the personal TTL is back at the default after a mint, even when it fails', function () {
    $admin = User::factory()->admin()->create();
    $this->service->create($admin, 'n', ['todo:read'], Lifetime::Y1);

    $next = $this->service->create($admin, 'n', ['todo:read'], Lifetime::D30);
    expect(jwtExp($next->plainText))->toBeBetween(now()->addDays(30)->timestamp - 120, now()->addDays(30)->timestamp + 120);

    // A failing mint (scope Passport does not know) must not leak the long TTL either.
    Passport::tokensCan(array_diff_key(ApiScopes::descriptions(), ['todo:write' => 1]));
    expect(fn () => $this->service->issue($admin, 'n', ['todo:write'], Lifetime::Y1))->toThrow(ValidationException::class);
    Passport::tokensCan(ApiScopes::descriptions());
    $after = $this->service->issue($admin, 'n', ['todo:read'], Lifetime::D30);
    expect(jwtExp($after->plainText))->toBeBetween(now()->addDays(30)->timestamp - 120, now()->addDays(30)->timestamp + 120);
});

test('a scope Passport would not honour rolls the create back', function () {
    $admin = User::factory()->admin()->create();
    Passport::tokensCan(array_diff_key(ApiScopes::descriptions(), ['todo:write' => 1]));

    expect(fn () => $this->service->create($admin, 'n', ['todo:read', 'todo:write'], Lifetime::D30))->toThrow(ValidationException::class);
    nothingWritten();
    Passport::tokensCan(ApiScopes::descriptions());
});

test('revoke marks the grant and the Passport row; revokeAll revokes every active grant', function () {
    $admin = User::factory()->admin()->create();
    $a = $this->service->create($admin, 'a', ['todo:read'], Lifetime::D30)->grant;
    $b = $this->service->create($admin, 'b', ['todo:read'], Lifetime::D30)->grant;
    $c = $this->service->create($admin, 'c', ['todo:read'], Lifetime::D30)->grant;

    $this->service->revoke($admin, $a);

    expect($a->fresh()->revoked_at)->not->toBeNull()->and($a->fresh()->revoked_by_id)->toBe($admin->id)
        ->and((bool) DB::table('oauth_access_tokens')->where('id', $a->token_id)->value('revoked'))->toBeTrue()
        ->and($this->service->revokeAll($admin))->toBe(2)
        ->and((bool) DB::table('oauth_access_tokens')->where('id', $c->token_id)->value('revoked'))->toBeTrue()
        ->and($this->service->activeGrantFor($b->token_id))->toBeNull();
});

test('list is family wide, active first, newest first, drops old revoked ones and never shows a token', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    $old = ApiGrant::factory()->create(['user_id' => $admin->id, 'created_at' => now()->subDays(5)]);
    $new = ApiGrant::factory()->create(['user_id' => $other->id, 'created_at' => now()->subDay()]);
    $revoked = ApiGrant::factory()->create(['user_id' => $admin->id, 'revoked_at' => now()->subDays(2), 'created_at' => now()]);
    ApiGrant::factory()->create(['user_id' => $admin->id, 'revoked_at' => now()->subDays(40)]);

    $list = $this->service->list($admin);

    expect($list->pluck('id')->all())->toBe([$new->id, $old->id, $revoked->id])
        ->and($list->first()->holder->name)->toBe($other->name)
        ->and(json_encode($list))->not->toContain('access_token');
});

test('touchLastUsed writes only when empty or older than 60 seconds', function () {
    $grant = ApiGrant::factory()->create(['last_used_at' => null]);

    $this->service->touchLastUsed($grant);
    $first = $grant->fresh()->last_used_at;
    expect($first)->not->toBeNull();

    $this->travel(30)->seconds();
    $this->service->touchLastUsed($grant->fresh());
    expect($grant->fresh()->last_used_at->timestamp)->toBe($first->timestamp);

    $this->travel(60)->seconds();
    $this->service->touchLastUsed($grant->fresh());
    expect($grant->fresh()->last_used_at->timestamp)->toBeGreaterThan($first->timestamp);
});

test('activeGrantFor honours our own expires_at', function () {
    $grant = ApiGrant::factory()->create(['token_id' => 'tok1', 'expires_at' => now()->subMinute()]);

    expect($this->service->activeGrantFor('tok1'))->toBeNull()
        ->and($this->service->findGrant($grant->id)?->id)->toBe($grant->id);
});

test('ApiActor mints a working JWT for any user', function () {
    $user = User::factory()->create();

    $headers = ApiActor::headers($user, ['todo:read']);

    expect($headers['Authorization'])->toStartWith('Bearer ey')
        ->and(ApiGrant::where('user_id', $user->id)->count())->toBe(1);
});
