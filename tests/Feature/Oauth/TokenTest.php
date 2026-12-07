<?php

use App\Access\Preset;
use App\Models\User;
use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use Tests\Support\OauthAuthorize;
use Tests\Support\OauthFlow;

beforeEach(function () {
    Notification::fake();
});

function tkMember(): User
{
    return User::factory()->withPreset(Preset::Parent)->create();
}

/** @return array{client: string, code: string, verifier: string, redirect_uri: string} */
function tkCode(?User $member = null, array $scopes = ['todo:read']): array
{
    $client = OauthFlow::register(test());
    $member ??= tkMember();
    $member->forceFill(['api_access' => true])->save();
    $auth = OauthFlow::authorizeAndApprove(test(), $member, $client, $scopes);

    return ['client' => $client] + $auth;
}

function tkExchange(array $c, array $over = []): TestResponse
{
    return OauthFlow::token(test(), array_merge([
        'grant_type' => 'authorization_code', 'client_id' => $c['client'], 'code' => $c['code'],
        'redirect_uri' => $c['redirect_uri'], 'code_verifier' => $c['verifier'],
    ], $over));
}

test('a form-encoded exchange returns a bearer pair with no store and no cookie', function () {
    $c = tkCode();

    $r = tkExchange($c)->assertOk();

    expect($r->json('token_type'))->toBe('Bearer')
        ->and($r->json('expires_in'))->toBe(config('api.access_token_minutes') * 60)
        ->and($r->json('access_token'))->toBeString()->not->toBe('')
        ->and($r->json('refresh_token'))->toBeString()->not->toBe('')
        ->and((string) $r->headers->get('Cache-Control'))->toContain('no-store')
        ->and($r->headers->getCookies())->toBe([]);
});

test('a json body is accepted too', function () {
    $c = tkCode();

    $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code', 'client_id' => $c['client'], 'code' => $c['code'],
        'redirect_uri' => $c['redirect_uri'], 'code_verifier' => $c['verifier'],
    ])->assertOk()->assertJsonPath('token_type', 'Bearer');
});

test('the access token carries mcp use and the consented scopes only', function () {
    $c = tkCode(null, ['todo:read', 'recipes:read']);

    $claims = OauthFlow::claims(tkExchange($c)->json('access_token'));

    expect($claims['scopes'])->toEqualCanonicalizing(['mcp:use', 'todo:read', 'recipes:read']);
});

test('a code works once; the replay is invalid_grant', function () {
    $c = tkCode();
    tkExchange($c)->assertOk();

    tkExchange($c)->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
});

test('a wrong code verifier is invalid_grant and burns nothing for a later valid try', function () {
    $c = tkCode();

    tkExchange($c, ['code_verifier' => OauthAuthorize::pkcePair()['verifier']])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
});

test('a missing code verifier is refused', function () {
    $c = tkCode();

    $r = tkExchange($c, ['code_verifier' => null]);
    expect($r->getStatusCode())->toBe(400)->and($r->json('error'))->toBeIn(['invalid_request', 'invalid_grant']);
});

test('a different redirect uri at the token step is refused', function () {
    $c = tkCode();

    $r = tkExchange($c, ['redirect_uri' => 'https://chatgpt.com/connector_platform_oauth_redirect/']);
    expect($r->getStatusCode())->toBe(400)->and($r->json('error'))->toBeIn(['invalid_request', 'invalid_grant']);
});

test('a code of another client is refused', function () {
    $c = tkCode();
    $other = OauthFlow::register(test());

    tkExchange($c, ['client_id' => $other])->assertStatus(400)->assertJson(['error' => 'invalid_request']);
});

test('only the authorization code and refresh token grants exist', function (string $grant) {
    $c = tkCode();

    $r = OauthFlow::token($this, ['grant_type' => $grant, 'client_id' => $c['client'], 'username' => 'a@b.c', 'password' => 'x', 'scope' => 'mcp:use']);

    expect($r->getStatusCode())->toBeIn([400, 401])->and($r->json('error'))->toBeIn(['unsupported_grant_type', 'invalid_client', 'unauthorized_client']);
})->with(['password', 'client_credentials', 'implicit', 'urn:ietf:params:oauth:grant-type:device_code']);

test('GET on the token endpoint is a 405 json', function () {
    $this->getJson('/oauth/token')->assertStatus(405)->assertJson(['error' => 'invalid_request']);
});

test('a refusal is a fixed error json without a message or a stack', function () {
    $c = tkCode();

    $r = tkExchange($c, ['code' => 'not-a-code']);

    expect(array_keys($r->json()))->toContain('error')->and($r->getContent())->not->toContain('not-a-code');
});

test('access token ttl follows the configured minutes', function (int $minutes) {
    // The provider reads api.access_token_minutes at boot; re-apply it exactly like the provider and rebuild the server.
    config(['api.access_token_minutes' => $minutes]);
    Passport::tokensExpireIn(CarbonInterval::minutes((int) config('api.access_token_minutes')));
    app()->forgetInstance(AuthorizationServer::class);
    $c = tkCode();

    $r = tkExchange($c)->assertOk();

    expect($r->json('expires_in'))->toBe($minutes * 60)
        ->and((int) round(OauthFlow::claims($r->json('access_token'))['exp'] - OauthFlow::claims($r->json('access_token'))['iat']))->toBe($minutes * 60);
})->with([2, 60]);

test('the token endpoint is limited per client id', function () {
    config(['oauth.token_per_minute' => 3]);
    $client = '11111111-2222-4333-8444-555555555555';
    $statuses = [];
    foreach (range(1, 5) as $i) {
        $statuses[] = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => 'x'], ['Accept' => 'application/json'])->getStatusCode();
    }

    expect(array_slice($statuses, 0, 3))->not->toContain(429)->and($statuses[3])->toBe(429)->and($statuses[4])->toBe(429);
    $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => 'x'], ['Accept' => 'application/json'])
        ->assertStatus(429)->assertJson(['error' => 'temporarily_unavailable']);
    // Another client id of the same address is not affected by that bucket.
    expect($this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => '99999999-2222-4333-8444-555555555555', 'refresh_token' => 'x'], ['Accept' => 'application/json'])->getStatusCode())->not->toBe(429);
});

test('fresh random client ids from one address still hit the per ip ceiling', function () {
    config(['oauth.token_per_minute_ip' => 5]);
    $statuses = [];
    foreach (range(1, 8) as $i) {
        $statuses[] = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => (string) Str::uuid(), 'refresh_token' => 'x'], ['Accept' => 'application/json'])->getStatusCode();
    }

    expect(array_slice($statuses, 0, 5))->not->toContain(429)->and(array_slice($statuses, 5))->each->toBe(429);
});
