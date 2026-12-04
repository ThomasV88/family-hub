<?php

use App\Access\Preset;
use App\Models\ApiGrant;
use App\Models\User;
use App\Oauth\ClientRegistry;
use App\Security\SensitiveSession;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Client;
use Tests\Support\OauthAuthorize;

beforeEach(function () {
    Notification::fake();
});

function azClient(string $platform = 'chatgpt', string $uri = OauthAuthorize::REDIRECT): Client
{
    return app(ClientRegistry::class)->register($platform, [$uri], 'dcr');
}

function azMember(bool $api = true): User
{
    $user = User::factory()->withPreset(Preset::Parent)->create();
    $user->forceFill(['api_access' => $api])->save();

    return $user;
}

/** @return array<string, string> the query of the redirect Location */
function azQuery(string $location): array
{
    parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

    return $q;
}

test('an unknown client gets our own error page and no redirect', function () {
    $client = azClient();
    $url = str_replace((string) $client->getKey(), '00000000-0000-0000-0000-000000000000', OauthAuthorize::authorizeUrl($client));

    $r = $this->actingAs(azMember())->get($url);

    $r->assertStatus(400)->assertInertia(fn (Assert $p) => $p->component('Oauth/Error', false)->where('code', 'invalid_client')->where('returnUrl', null));
    expect($r->headers->has('Location'))->toBeFalse();
});

test('a missing client id is an invalid client, also for a guest', function () {
    $this->get('/oauth/authorize?response_type=code')->assertStatus(400)
        ->assertInertia(fn (Assert $p) => $p->component('Oauth/Error', false)->where('code', 'invalid_client'));
});

test('a redirect that is not exactly registered is refused without a redirect', function (string $evil) {
    $client = azClient();

    $r = $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client, ['redirect_uri' => $evil]));

    $r->assertStatus(400)->assertInertia(fn (Assert $p) => $p->component('Oauth/Error', false)->where('code', 'invalid_redirect')->where('returnUrl', null));
    expect($r->headers->has('Location'))->toBeFalse();
})->with([
    'other host' => 'https://evil.example/connector_platform_oauth_redirect',
    'extra path' => OauthAuthorize::REDIRECT.'/x',
    'query appended' => OauthAuthorize::REDIRECT.'?a=b',
    'subdomain' => 'https://x.chatgpt.com/connector_platform_oauth_redirect',
    'trailing slash' => OauthAuthorize::REDIRECT.'/',
    'upper case' => 'https://chatgpt.com/CONNECTOR_platform_oauth_redirect',
]);

test('a missing redirect uri is refused', function () {
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl(azClient(), ['redirect_uri' => null]))
        ->assertStatus(400)->assertInertia(fn (Assert $p) => $p->where('code', 'invalid_redirect'));
});

test('loopback redirects need the exact port', function () {
    $client = azClient('local', 'http://127.0.0.1:4000/cb');

    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client, ['redirect_uri' => 'http://127.0.0.1:5000/cb']))
        ->assertStatus(400)->assertInertia(fn (Assert $p) => $p->where('code', 'invalid_redirect'));
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client))->assertOk();
});

test('protocol mistakes redirect to the registered uri with an error and the state', function (array $override, string $error) {
    $client = azClient();

    $r = $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client, $override));

    $r->assertRedirect();
    $q = azQuery($r->headers->get('Location'));
    expect($r->headers->get('Location'))->toStartWith(OauthAuthorize::REDIRECT.'?')
        ->and($q['error'])->toBe($error)
        ->and($q['state'] ?? null)->toBe(array_key_exists('state', $override) ? null : 'st4te');
})->with([
    'missing state' => [['state' => null], 'invalid_request'],
    'pkce plain' => [['code_challenge_method' => 'plain'], 'invalid_request'],
    'pkce method missing' => [['code_challenge_method' => null], 'invalid_request'],
    'pkce lowercase' => [['code_challenge_method' => 's256'], 'invalid_request'],
    'challenge missing' => [['code_challenge' => null], 'invalid_request'],
    'wrong resource' => [['resource' => 'https://evil.example/mcp'], 'invalid_target'],
    'resource other path' => [['resource' => 'http://localhost/api'], 'invalid_target'],
    'scope without mcp use' => [['scope' => 'todo:read'], 'invalid_scope'],
    'unknown scope' => [['scope' => 'mcp:use bogus:scope'], 'invalid_scope'],
    'implicit' => [['response_type' => 'token'], 'unsupported_response_type'],
]);

test('the pkce downgrade error says S256 is required', function () {
    $r = $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl(azClient(), ['code_challenge_method' => 'plain']));

    expect(azQuery($r->headers->get('Location'))['error_description'])->toBe('PKCE S256 required');
});

test('the resource may carry a trailing slash, may be absent and no scope means mcp use', function (string $kind) {
    $mcp = rtrim((string) config('app.url'), '/').'/mcp';
    $resource = ['exact' => $mcp, 'trailing slash' => $mcp.'/', 'absent' => null][$kind];
    $client = azClient();
    $member = azMember();

    $this->actingAs($member)->get(OauthAuthorize::authorizeUrl($client, ['resource' => $resource, 'scope' => null]))
        ->assertOk()->assertInertia(fn (Assert $p) => $p->component('Oauth/Authorize', false));

    OauthAuthorize::approve($this, ['todo:read'])->assertStatus(409);
    expect(ApiGrant::where('kind', 'oauth')->sole()->scopes)->toBe(['mcp:use', 'todo:read']);
})->with(['exact', 'trailing slash', 'absent']);

test('a guest is sent to sign in and the intended url is the authorize url', function () {
    $client = azClient();
    $url = OauthAuthorize::authorizeUrl($client);

    $this->get($url)->assertRedirect('/login');

    expect(session('url.intended'))->toBe($url);
});

test('a member without API access sees the ask-your-admin page with a way back', function () {
    $client = azClient();

    $r = $this->actingAs(azMember(false))->get(OauthAuthorize::authorizeUrl($client));

    $r->assertStatus(403)->assertInertia(function (Assert $p) {
        $p->component('Oauth/Error', false)->where('code', 'api_access_required')->has('returnUrl');
    });
    $back = $r->inertiaProps('returnUrl');
    expect($back)->toStartWith(OauthAuthorize::REDIRECT.'?')
        ->and(azQuery($back))->toBe(['error' => 'access_denied', 'state' => 'st4te']);
});

test('a child without sign-in is not offered consent', function () {
    $client = azClient();
    $child = User::factory()->child()->create();
    $child->forceFill(['api_access' => true])->save();

    $this->actingAs($child)->get(OauthAuthorize::authorizeUrl($client))->assertRedirect();
});

test('consent carries the contract props and never leaks the redirect uri', function () {
    $client = azClient();
    $member = azMember();

    $this->actingAs($member)->get(OauthAuthorize::authorizeUrl($client))->assertOk()->assertInertia(function (Assert $p) use ($member) {
        $p->component('Oauth/Authorize', false)
            ->where('client', ['name' => 'ChatGPT', 'platform' => 'chatgpt', 'redirectHost' => 'chatgpt.com'])
            ->where('member', ['name' => $member->name])
            ->where('approveUrl', '/oauth/authorize')->where('denyUrl', '/oauth/authorize')
            ->has('authToken')
            ->has('modules', 6)
            ->where('modules.0.key', 'todo')->where('modules.0.read.default', true)
            ->where('modules.4.key', 'finance')->where('modules.4.read.default', false)->where('modules.4.sensitive', true)
            ->where('extras.delete', ['scope' => 'delete', 'default' => false])
            ->where('extras.healthDocuments.available', false);
    });
});

test('a second connection of the same client still shows consent', function () {
    $client = azClient();
    $member = azMember();

    $this->actingAs($member)->get(OauthAuthorize::authorizeUrl($client))->assertOk();
    OauthAuthorize::approve($this, ['todo:read'])->assertStatus(409);

    $this->get(OauthAuthorize::authorizeUrl($client))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Oauth/Authorize', false));
});

test('anti-framing headers are set for the oauth locations', function () {
    $snippet = file_get_contents(base_path('docker/nginx/snippets/security-headers.conf'));
    $locations = file_get_contents(base_path('docker/nginx/snippets/laravel-locations.conf'));

    expect($snippet)->toContain("frame-ancestors 'none'")->and($snippet)->toContain('X-Frame-Options "DENY"')
        ->and($locations)->toContain('location ^~ /oauth/');
    preg_match('#location \^~ /oauth/ \{.*?\n\}#s', $locations, $m);
    expect($m[0] ?? '')->toContain('security-headers.conf');
});

test('approve returns an inertia location with the code and the original state', function () {
    $client = azClient();
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client))->assertOk();

    $r = OauthAuthorize::approve($this, ['todo:read', 'todo:write']);

    $r->assertStatus(409);
    $loc = $r->headers->get('X-Inertia-Location');
    $q = azQuery($loc);
    expect($loc)->toStartWith(OauthAuthorize::REDIRECT.'?')->and($q['state'])->toBe('st4te')->and($q['code'])->not->toBe('')
        ->and(ApiGrant::where('kind', 'oauth')->sole()->scopes)->toBe(['mcp:use', 'todo:read', 'todo:write']);
});

test('approve narrows the stored grant to the ticks and drops scopes the level cannot use', function () {
    $client = azClient();
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client))->assertOk();

    OauthAuthorize::approve($this, ['todo:read', 'health:read', 'nonsense', 'recipes:write'])->assertStatus(409);

    expect(ApiGrant::where('kind', 'oauth')->sole()->scopes)->toBe(['mcp:use', 'todo:read', 'recipes:write']);
});

test('sensitive scopes and delete need a recent confirmation and nothing is granted before it', function (array $scopes) {
    $client = azClient();
    $member = azMember();
    $this->app->scoped(SensitiveSession::class, fn () => new SensitiveSession); // the suite default is always fresh
    $this->actingAs($member)->get(OauthAuthorize::authorizeUrl($client))->assertOk();

    $stale = OauthAuthorize::approve($this, $scopes);
    $stale->assertStatus(423)->assertJsonPath('error', 'confirm_required');
    expect(ApiGrant::where('kind', 'oauth')->count())->toBe(0);

    app(SensitiveSession::class)->confirm();
    OauthAuthorize::approve($this, $scopes)->assertStatus(409);
    expect(ApiGrant::where('kind', 'oauth')->sole()->scopes)->toBe(['mcp:use', ...$scopes]);
})->with([
    'finance read' => [['finance:read']],
    'delete' => [['todo:write', 'delete']],
]);

test('invalid choices are refused and keep the consent replayable', function () {
    $client = azClient();
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client))->assertOk();
    $token = session('authToken');

    OauthAuthorize::approve($this, [], $token)->assertSessionHasErrors('scopes');
    OauthAuthorize::approve($this, ['todo:read', 'delete'], $token)->assertSessionHasErrors('scopes');
    $this->postJson('/oauth/authorize', ['auth_token' => $token, 'scopes' => []])->assertStatus(422);
    OauthAuthorize::approve($this, ['todo:read'], $token)->assertStatus(409);
});

test('a wrong or missing auth token is a 400 and consumes the consent', function () {
    $client = azClient();
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client))->assertOk();
    $good = session('authToken');

    OauthAuthorize::approve($this, ['todo:read'], 'wrong')->assertStatus(400);
    OauthAuthorize::approve($this, ['todo:read'], $good)->assertStatus(400);
    expect(ApiGrant::where('kind', 'oauth')->count())->toBe(0);
});

test('approve without a consent in the session is a 400', function () {
    $this->actingAs(azMember());

    OauthAuthorize::approve($this, ['todo:read'], 'x')->assertStatus(400);
});

test('a consent started by someone else cannot be approved', function () {
    $client = azClient();
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client))->assertOk();
    $token = session('authToken');

    $this->actingAs(azMember());
    OauthAuthorize::approve($this, ['todo:read'], $token)->assertStatus(400);
    expect(ApiGrant::where('kind', 'oauth')->count())->toBe(0);
});

test('approve and deny need API access', function () {
    $this->actingAs(azMember(false));

    OauthAuthorize::approve($this, ['todo:read'], 'x')->assertForbidden();
    OauthAuthorize::deny($this, 'x')->assertForbidden();
});

test('approve and deny without the csrf token never reach the controller', function () {
    $client = azClient();
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client))->assertOk();
    $token = session('authToken');
    $this->app['env'] = 'production'; // the framework skips the forgery check while running unit tests

    try {
        // The app turns the expired-page answer (419) into a redirect to sign in; either way no grant and no redirect to the client.
        $post = $this->withHeaders(['X-Inertia' => 'true'])->post('/oauth/authorize', ['auth_token' => $token, 'scopes' => ['todo:read']]);
        $delete = $this->withHeaders(['X-Inertia' => 'true'])->delete('/oauth/authorize', ['auth_token' => $token]);
    } finally {
        $this->app['env'] = 'testing';
    }

    foreach ([$post, $delete] as $r) {
        expect($r->status())->not->toBe(409)->and($r->headers->has('X-Inertia-Location'))->toBeFalse();
    }
    expect(ApiGrant::where('kind', 'oauth')->count())->toBe(0)->and(session('authToken'))->toBe($token);
});

test('deny sends access_denied with the state and changes nothing', function () {
    $client = azClient();
    $this->actingAs(azMember())->get(OauthAuthorize::authorizeUrl($client))->assertOk();

    $r = OauthAuthorize::deny($this);

    $r->assertStatus(409);
    $loc = $r->headers->get('X-Inertia-Location');
    expect($loc)->toStartWith(OauthAuthorize::REDIRECT.'?')
        ->and(azQuery($loc))->toMatchArray(['error' => 'access_denied', 'state' => 'st4te'])
        ->and(ApiGrant::where('kind', 'oauth')->count())->toBe(0);
});

test('the controllers never use the stock auto approve', function () {
    foreach (glob(app_path('Http/Controllers/Oauth/*.php')) as $file) {
        expect(file_get_contents($file))->not->toContain('hasGrantedScopes')->and(file_get_contents($file))->not->toContain('skipsAuthorization');
    }
});
