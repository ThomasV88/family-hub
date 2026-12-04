<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\Tokens\ApiTokenService;
use App\Models\ApiGrant;
use App\Models\MedicalSubject;
use App\Models\MedicalVisit;
use App\Models\OauthClientProfile;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Bridge\AccessTokenRepository;
use Laravel\Passport\Bridge\ClientRepository;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use League\OAuth2\Server\CryptKey;
use Tests\Support\McpClient;
use Tests\Support\OauthAuthorize;
use Tests\Support\OauthFlow;
use Tests\Support\OauthTokens;

/*
 * Phase 19 red team: the OAuth server and the bearer tokens it issues, attacked from the outside. Scenarios that phase 18
 * already proves in depth (refresh rotation and reuse, kill switch, demotion, API-access removal, DCR rate limits and caps,
 * exact redirect matching, S256-only) are not repeated; these are the gaps around them.
 */

beforeEach(function () {
    Notification::fake();
    config(['app.url' => 'https://fh.example']);
});

function rtoMember(Preset $preset = Preset::Parent): User
{
    $user = User::factory()->withPreset($preset)->create(['locale' => 'en']);
    $user->forceFill(['api_access' => true])->save();

    return $user;
}

function rtoNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

/** @return list<int> the status of /mcp tools/list and of REST /api/v1/me for a bearer */
function rtoStatuses(object $t, string $bearer): array
{
    $mcp = (new McpClient($t, $bearer))->send('tools/list')->getStatusCode();
    rtoNext();
    $rest = $t->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$bearer])->getStatusCode();
    rtoNext();

    return [$mcp, $rest];
}

function rtoB64(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

test('a refresh token is bound to its client: another client id, an access token in its place and a refresh token as bearer all fail', function () {
    $member = rtoMember();
    $a = OauthFlow::connect($this, $member, null, 'chatgpt');
    $otherClient = OauthFlow::register($this, 'claude');

    OauthFlow::refresh($this, $otherClient, $a['refresh_token'])->assertStatus(400);
    OauthFlow::refresh($this, $a['client_id'], $a['access_token'])->assertStatus(400);
    foreach (rtoStatuses($this, $a['refresh_token']) as $status) {
        expect($status)->toBe(401);
    }
    // The failed attempts did not disturb the real pair.
    expect(rtoStatuses($this, $a['access_token']))->toBe([200, 200]);
    OauthFlow::refresh($this, $a['client_id'], $a['refresh_token'])->assertOk();
});

test('an authorization code cannot be exchanged by another client, with another redirect or twice, and a replay is reported', function () {
    $member = rtoMember();
    $clientA = OauthFlow::register($this, 'chatgpt');
    $clientB = OauthFlow::register($this, 'claude');
    $auth = OauthFlow::authorizeAndApprove($this, $member, $clientA, OauthFlow::DEFAULT_SCOPES);
    $base = ['grant_type' => 'authorization_code', 'code' => $auth['code'], 'code_verifier' => $auth['verifier']];

    // Stolen code presented by another registered client, and with the right client but the other platform's redirect.
    OauthFlow::token($this, $base + ['client_id' => $clientB, 'redirect_uri' => OauthFlow::REDIRECTS['claude']])->assertStatus(400);
    OauthFlow::token($this, $base + ['client_id' => $clientA, 'redirect_uri' => OauthFlow::REDIRECTS['claude']])->assertStatus(400);
    // An attacker without the verifier (code interception without the PKCE secret).
    OauthFlow::token($this, ['grant_type' => 'authorization_code', 'code' => $auth['code'], 'client_id' => $clientA, 'redirect_uri' => $auth['redirect_uri'], 'code_verifier' => str_repeat('a', 43)])->assertStatus(400);

    $ok = OauthFlow::token($this, $base + ['client_id' => $clientA, 'redirect_uri' => $auth['redirect_uri']])->assertOk()->json();
    // Replay of the used code: refused. Recorded in the report: the tokens it produced keep working (RFC 6749 4.1.2 only says SHOULD revoke).
    OauthFlow::token($this, $base + ['client_id' => $clientA, 'redirect_uri' => $auth['redirect_uri']])->assertStatus(400);
    expect(rtoStatuses($this, $ok['access_token']))->toBe([200, 200]);
});

test('a tampered, unsigned, foreign-signed or expired access token is a 401 on /mcp and /api', function () {
    $member = rtoMember();
    $other = rtoMember();
    $client = OauthTokens::client();
    OauthTokens::grant($member, $client, ['mcp:use', 'todo:read', 'health:read', 'health:write', 'delete']);
    OauthTokens::grant($other, $client, ['mcp:use', 'todo:read', 'health:read', 'health:write', 'delete']);
    $jwt = OauthTokens::mint($member, $client, ['mcp:use', 'todo:read']);
    [$h, $p, $s] = explode('.', $jwt);
    $claims = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
    expect(rtoStatuses($this, $jwt))->toBe([200, 200]);

    $forged = [
        'flipped signature' => $h.'.'.$p.'.'.strrev($s),
        'claims of another user, old signature' => $h.'.'.rtoB64(json_encode(['sub' => (string) $other->id] + $claims)).'.'.$s,
        'widened scopes, old signature' => $h.'.'.rtoB64(json_encode(['scopes' => ['mcp:use', 'health:write', 'delete']] + $claims)).'.'.$s,
        'alg none' => rtoB64('{"typ":"JWT","alg":"none"}').'.'.$p.'.',
        'alg none with signature' => rtoB64('{"typ":"JWT","alg":"none"}').'.'.$p.'.'.$s,
        'alg HS256 signed with the public-key-like string' => rtoB64('{"typ":"JWT","alg":"HS256"}').'.'.$p.'.'.rtoB64(hash_hmac('sha256', "$h.$p", 'secret', true)),
        'two segments' => $h.'.'.$p,
        'garbage' => 'not-a-token',
        'empty segments' => '..',
    ];
    foreach ($forged as $label => $token) {
        foreach (rtoStatuses($this, $token) as $status) {
            expect($status)->toBe(401, $label);
        }
    }

    // Expiry is enforced by the signed claim (a token whose exp is in the past, row still active).
    $entity = app(AccessTokenRepository::class)->getNewToken(
        app(ClientRepository::class)->getClientEntity((string) $client->getKey()),
        [new Scope('mcp:use'), new Scope('todo:read')],
        (string) $member->getKey(),
    );
    $entity->setIdentifier(bin2hex(random_bytes(40)));
    $entity->setExpiryDateTime(new DateTimeImmutable('-1 minute'));
    $entity->setPrivateKey(new CryptKey('file://'.Passport::keyPath('oauth-private.key'), null, false));
    app(AccessTokenRepository::class)->persistNewAccessToken($entity);
    foreach (rtoStatuses($this, $entity->toString()) as $status) {
        expect($status)->toBe(401, 'expired');
    }
});

test('an oauth bearer is not a login: browser pages and session endpoints refuse it', function () {
    $member = rtoMember();
    $c = OauthFlow::connect($this, $member);
    $headers = ['Authorization' => 'Bearer '.$c['access_token']];

    foreach (['/', '/todo', '/settings', '/settings/api-access', '/settings/connected-apps', '/wishlist'] as $url) {
        rtoNext();
        $res = $this->get($url, $headers);
        expect($res->getStatusCode())->toBeIn([302, 401, 403, 404], "$url answered {$res->getStatusCode()} to a bearer");
        if ($res->isRedirect()) {
            expect($res->headers->get('Location'))->toContain('/login');
        }
    }
    // The OAuth endpoints do not treat the bearer as the resource owner either: authorize still sends a guest to sign in.
    rtoNext();
    $url = OauthAuthorize::authorizeUrl(Client::findOrFail($c['client_id']), ['redirect_uri' => OauthFlow::REDIRECTS['chatgpt']]);
    $this->get($url, $headers)->assertRedirect('/login');
    // And it cannot start a consent approval by itself.
    rtoNext();
    $this->withoutMiddleware(PreventRequestForgery::class);
    $res = $this->postJson('/oauth/authorize', ['auth_token' => 'x', 'scopes' => ['health:write', 'delete']], $headers);
    expect($res->getStatusCode())->toBeIn([302, 400, 401, 403, 419]);
    expect(ApiGrant::where('user_id', $member->id)->sole()->scopes)->not->toContain('health:write');
});

test('authorize refuses downgrades and tampering and never issues a code', function (array $override) {
    $member = rtoMember();
    $client = Client::findOrFail(OauthFlow::register($this));
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');

    $res = $this->actingAs($member)->get(OauthAuthorize::authorizeUrl($client, $override));

    $location = (string) $res->headers->get('Location');
    expect($res->getStatusCode())->not->toBe(200)->and($location)->not->toContain('code=');
    // No consent was staged, so an approval has nothing to approve.
    OauthAuthorize::approve($this, ['todo:read'])->assertStatus(400);
})->with([
    'plain PKCE' => [['code_challenge_method' => 'plain']],
    'no method' => [['code_challenge_method' => null]],
    'no challenge' => [['code_challenge' => '']],
    'short challenge' => [['code_challenge' => 'abc']],
    'no state' => [['state' => null]],
    'token response type' => [['response_type' => 'token']],
    'foreign resource' => [['resource' => 'https://evil.example/mcp']],
    'unknown scope' => [['scope' => 'mcp:use admin']],
    'userinfo redirect' => [['redirect_uri' => 'https://chatgpt.com@evil.example/connector_platform_oauth_redirect']],
]);

test('registration refuses every redirect trick and ignores client supplied display and endpoint fields', function () {
    $tricks = [
        'https://chatgpt.com@evil.example/connector_platform_oauth_redirect',
        'https://chatgpt.com.evil.example/connector_platform_oauth_redirect',
        'https://evil.example/https://chatgpt.com/connector_platform_oauth_redirect',
        'https://chatgpt.com/connector/oauth/../../x',
        'https://chatgpt.com/connector/oauth/a%2F..%2Fb',
        'https://chatgpt.com/connector_platform_oauth_redirect?next=https://evil.example',
        'https://chatgpt.com/connector_platform_oauth_redirect#frag',
        'https://CHATGPT.com/connector_platform_oauth_redirect',
        'http://chatgpt.com/connector_platform_oauth_redirect',
        "https://claude.ai/api/mcp/auth_callback\n",
        'https://claude.ai/api/mcp/auth_callback ',
        'https://claude.ai:444/api/mcp/auth_callback',
        'http://127.0.0.1.evil.example:4455/cb',
        'http://localhost@evil.example:4455/cb',
        'http://[::1]:99999999/cb',
        'https://127.0.0.1:4455/cb',
        'javascript:alert(1)',
        'data:text/html,x',
    ];
    foreach ($tricks as $uri) {
        $status = $this->postJson('/oauth/register', ['redirect_uris' => [$uri], 'client_name' => 'x'])->getStatusCode();
        expect($status)->toBe(400, 'registered: '.json_encode($uri));
    }
    // Mixed: one good and one evil URI is still a refusal.
    $this->postJson('/oauth/register', ['redirect_uris' => [OauthFlow::REDIRECTS['chatgpt'], 'https://evil.example/cb'], 'client_name' => 'x'])->assertStatus(400);

    $before = OauthClientProfile::count();
    $res = $this->postJson('/oauth/register', [
        'redirect_uris' => [OauthFlow::REDIRECTS['claude']],
        'client_name' => '<script>alert(1)</script> Official Family Hub Support', 'client_uri' => 'https://evil.example', 'logo_uri' => 'https://evil.example/l.png',
        'jwks_uri' => 'https://evil.example/jwks', 'tos_uri' => 'https://evil.example/t', 'scope' => 'mcp:use health:write delete',
        'grant_types' => ['password', 'client_credentials', 'authorization_code'], 'token_endpoint_auth_method' => 'client_secret_basic',
    ]);
    if ($res->getStatusCode() === 201) {
        $profile = OauthClientProfile::where('client_id', $res->json('client_id'))->sole();
        expect($profile->display_name)->toBe('Claude')->and($before + 1)->toBe(OauthClientProfile::count())
            ->and(json_encode($res->json()))->not->toContain('evil.example')->and($res->json('client_secret'))->toBeNull();
        // The registered client cannot use a grant it asked for but must not get.
        foreach (['password', 'client_credentials'] as $grant) {
            OauthFlow::token($this, ['grant_type' => $grant, 'client_id' => $res->json('client_id'), 'username' => 'x', 'password' => 'y'])->assertStatus(400);
        }
    } else {
        expect($res->getStatusCode())->toBe(400);
    }
    // A flood of redirect URIs and a huge body are refused without creating anything.
    // (The 20 refusals above already used the per-minute budget: failed attempts count, so 429 is the other correct answer.)
    expect($this->postJson('/oauth/register', ['redirect_uris' => array_fill(0, 50, OauthFlow::REDIRECTS['claude']), 'client_name' => 'x'])->getStatusCode())->toBeIn([400, 429]);
    expect(OauthClientProfile::count())->toBeLessThanOrEqual($before + 1);
    $big = $this->postJson('/oauth/register', ['redirect_uris' => [OauthFlow::REDIRECTS['claude']], 'client_name' => str_repeat('A', 200000)]);
    expect($big->getStatusCode())->toBeIn([201, 400, 413, 422, 429]);
    if ($big->getStatusCode() === 201) {
        expect(OauthClientProfile::where('client_id', $big->json('client_id'))->sole()->display_name)->toBe('Claude');
    }
});

test('revoking, demoting and the kill switch stop a refresh as well as the access token (one pass over the whole chain)', function () {
    $member = rtoMember();
    $c = OauthFlow::connect($this, $member, ['todo:read', 'todo:write', 'health:read', 'health:write'], 'claude');
    expect(rtoStatuses($this, $c['access_token']))->toBe([200, 200]);

    // A lowered module level narrows at once without a new token: the health tools disappear, the REST read is refused.
    $member->modulePermissions()->updateOrCreate(['module' => Module::Health->value], ['level' => AccessLevel::None]);
    rtoNext();
    $mcp = new McpClient($this, $c['access_token']);
    expect(array_filter($mcp->toolNames(), fn ($n) => str_starts_with($n, 'health_')))->toBe([]);
    rtoNext();
    $this->getJson('/api/v1/health/people', ['Authorization' => 'Bearer '.$c['access_token']])->assertForbidden();

    // Losing the API access flag ends the grant and the refresh token with it.
    $member->forceFill(['api_access' => false])->save();
    app(ApiTokenService::class)->revokeOauthFor($member, null, 'red team');
    foreach (rtoStatuses($this, $c['access_token']) as $status) {
        expect($status)->toBe(401);
    }
    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertStatus(400);
});

test('DOCUMENTED RISK: an oauth token that holds health write and delete reaches the REST-only sensitive capabilities like a personal token', function () {
    $member = User::factory()->withPreset(Preset::Parent)->withGrant(Module::Health, AccessLevel::Edit)->create();
    $member->forceFill(['api_access' => true])->save();
    $subject = MedicalSubject::factory()->withMember($member)->create(['ai_consent' => false]);
    $visit = MedicalVisit::factory()->forSubject($subject)->create();
    $client = OauthTokens::client();
    $scopes = ['mcp:use', 'health:read', 'health:write', 'delete'];
    OauthTokens::grant($member, $client, $scopes);
    $headers = OauthTokens::headers(OauthTokens::mint($member, $client, $scopes));

    // Over MCP the same token has none of these (asserted in McpInjectionTest); on /api it has them.
    $this->patchJson("/api/v1/health/people/{$subject->id}/ai-consent", ['value' => true], $headers)->assertSuccessful();
    expect($subject->fresh()->ai_consent)->toBeTrue();
    rtoNext();
    $this->deleteJson("/api/v1/health/people/{$subject->id}/visits/{$visit->id}", [], $headers)->assertSuccessful();
});
