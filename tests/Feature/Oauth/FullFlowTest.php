<?php

use App\Access\Preset;
use App\Api\Tokens\ApiTokenService;
use App\Models\ApiGrant;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\McpClient;
use Tests\Support\OauthAuthorize;
use Tests\Support\OauthFlow;

beforeEach(function () {
    Notification::fake();
    config(['app.url' => 'https://fh.example']);
});

function ffTimed(callable $step): mixed
{
    $start = microtime(true);
    $result = $step();
    expect(microtime(true) - $start)->toBeLessThan(2.0);

    return $result;
}

test('the complete connect, use, refresh and revoke journey', function (string $platform) {
    $member = User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
    $member->forceFill(['api_access' => true])->save();

    // 1. No token: 401 pointing at the resource metadata.
    $challenge = ffTimed(fn () => (new McpClient($this, 'nope'))->send('tools/list'));
    expect($challenge->getStatusCode())->toBe(401);
    preg_match('/resource_metadata="([^"]+)"/', (string) $challenge->headers->get('WWW-Authenticate'), $m);
    expect($m[1] ?? '')->toBe('https://fh.example/.well-known/oauth-protected-resource/mcp');

    // 2. Discovery.
    $resource = ffTimed(fn () => $this->getJson(parse_url($m[1], PHP_URL_PATH)))->assertOk();
    expect($resource->json('resource'))->toBe('https://fh.example/mcp')->and($resource->json('authorization_servers'))->toBe(['https://fh.example']);
    $as = ffTimed(fn () => $this->getJson('/.well-known/oauth-authorization-server'))->assertOk();
    expect($as->json('token_endpoint'))->toBe('https://fh.example/oauth/token')->and($as->json('code_challenge_methods_supported'))->toBe(['S256']);

    // 3. DCR, then authorize as a guest: sent to sign in, and back after login with the consent page.
    $clientId = ffTimed(fn () => OauthFlow::register($this, $platform));
    $pkce = OauthAuthorize::pkcePair();
    $redirect = OauthFlow::REDIRECTS[$platform];
    $url = '/oauth/authorize?'.http_build_query([
        'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => $redirect, 'scope' => 'mcp:use', 'state' => 'abc',
        'code_challenge' => $pkce['challenge'], 'code_challenge_method' => 'S256', 'resource' => 'https://fh.example/mcp',
    ]);
    $this->get($url)->assertRedirect('/login');
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    ffTimed(fn () => $this->actingAs($member)->get($url))->assertOk();

    // 4. Consent with the default ticks, code, token.
    $approve = OauthAuthorize::approve($this, OauthFlow::DEFAULT_SCOPES)->assertStatus(409);
    parse_str((string) parse_url((string) $approve->headers->get('X-Inertia-Location'), PHP_URL_QUERY), $q);
    expect($q['state'])->toBe('abc');
    $token = ffTimed(fn () => OauthFlow::token($this, [
        'grant_type' => 'authorization_code', 'client_id' => $clientId, 'code' => $q['code'], 'redirect_uri' => $redirect, 'code_verifier' => $pkce['verifier'],
    ]))->assertOk()->json();

    // 5. The tools: todo, shopping, recipes, wishlist; no finance or health.
    $mcp = new McpClient($this, $token['access_token']);
    ffTimed(fn () => $mcp->initialize())['result'];
    $mcp->notify();
    $names = ffTimed(fn () => $mcp->toolNames());
    expect($names)->toContain('todo_create_task')
        ->and(collect($names)->filter(fn ($n) => Str::startsWith($n, ['shopping_', 'recipes_', 'wishlist_']))->count())->toBeGreaterThan(0)
        ->and(collect($names)->filter(fn ($n) => Str::startsWith($n, ['finance_', 'health_']))->all())->toBe([]);

    // 6. A write through the tool is visible in the web app's data.
    $call = ffTimed(fn () => $mcp->callTool('todo_create_task', ['title' => 'Full flow '.$platform, 'idempotency_key' => (string) Str::uuid()]));
    expect($call['result']['isError'] ?? false)->toBeFalse()->and(Task::where('title', 'Full flow '.$platform)->exists())->toBeTrue();

    // 7. Refresh: the new token works, the old one does not.
    $new = ffTimed(fn () => OauthFlow::refresh($this, $clientId, $token['refresh_token']))->assertOk()->json();
    expect((new McpClient($this, $token['access_token']))->send('tools/list')->getStatusCode())->toBe(401)
        ->and((new McpClient($this, $new['access_token']))->send('tools/list')->getStatusCode())->toBe(200);

    // 8. Reuse of the rotated refresh token after the grace kills everything.
    $this->travel(11)->seconds();
    OauthFlow::refresh($this, $clientId, $token['refresh_token'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    expect((new McpClient($this, $new['access_token']))->send('tools/list')->getStatusCode())->toBe(401);
})->with(['chatgpt', 'claude', 'local']);

test('revoking the grant makes the next call a 401', function (string $platform) {
    $member = User::factory()->withPreset(Preset::Parent)->create();
    $c = OauthFlow::connect($this, $member, null, $platform);
    $mcp = new McpClient($this, $c['access_token']);
    expect($mcp->send('tools/list')->getStatusCode())->toBe(200);

    app(ApiTokenService::class)->revokeOauth($member, ApiGrant::where('kind', 'oauth')->sole());

    expect($mcp->send('tools/list')->getStatusCode())->toBe(401);
    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertStatus(400);
})->with(['chatgpt', 'claude', 'local']);

test('a second consent with narrower scopes narrows the live token at once', function () {
    $member = User::factory()->withPreset(Preset::Parent)->create();
    $c = OauthFlow::connect($this, $member);
    $mcp = new McpClient($this, $c['access_token']);
    expect(collect($mcp->toolNames())->contains(fn ($n) => Str::startsWith($n, 'shopping_')))->toBeTrue();

    $auth = OauthFlow::authorizeAndApprove($this, $member, $c['client_id'], ['todo:read', 'todo:write']);
    expect($auth['code'])->not->toBe('');

    $names = $mcp->toolNames();
    expect(collect($names)->contains(fn ($n) => Str::startsWith($n, 'shopping_')))->toBeFalse()
        ->and($names)->toContain('todo_create_task');
});
