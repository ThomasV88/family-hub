<?php

use App\Access\Preset;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\McpClient;
use Tests\Support\OauthAuthorize;
use Tests\Support\OauthFlow;

beforeEach(function () {
    Notification::fake();
    config(['session.driver' => 'database', 'app.url' => 'https://fh.example']);
});

function ossNoCookie($response): void
{
    expect($response->headers->has('Set-Cookie'))->toBeFalse()->and($response->headers->getCookies())->toBe([]);
}

test('metadata, registration, token and /mcp set no cookie and create no session row', function () {
    $member = User::factory()->withPreset(Preset::Parent)->create();
    $member->forceFill(['api_access' => true])->save();
    $before = DB::table('sessions')->count();

    $responses = [
        $this->getJson('/.well-known/oauth-protected-resource')->assertOk(),
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk(),
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk(),
        $this->getJson('/.well-known/oauth-authorization-server/mcp')->assertOk(),
        $this->postJson('/oauth/register', ['redirect_uris' => [OauthFlow::REDIRECTS['chatgpt']], 'client_name' => 'x'])->assertCreated(),
        $this->postJson('/oauth/register', ['redirect_uris' => ['http://evil.example/cb']]),
        $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'client_id' => 'nope', 'code' => 'nope', 'redirect_uri' => 'https://x', 'code_verifier' => 'x'], ['Accept' => 'application/json']),
        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => 'nope', 'refresh_token' => 'nope'], ['Accept' => 'application/json']),
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']),
        (new McpClient($this, 'garbage'))->send('tools/list'),
    ];
    foreach ($responses as $response) {
        ossNoCookie($response);
    }
    expect(DB::table('sessions')->count())->toBe($before);

    // The same holds for the success paths of token and /mcp (a real connect uses the web session only for the consent steps).
    $c = OauthFlow::connect($this, $member);
    $sessionsAfterConnect = DB::table('sessions')->count();
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    $mcp = new McpClient($this, $c['access_token']);
    $ok = [
        $mcp->send('tools/list'),
        $mcp->callToolRaw('todo_list_tasks'),
        OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk(),
    ];
    foreach ($ok as $response) {
        ossNoCookie($response);
    }
    expect(DB::table('sessions')->count())->toBe($sessionsAfterConnect);
});

test('the browser consent steps use the web session and pull Passport session keys once decided', function () {
    $this->withoutMiddleware(PreventRequestForgery::class);
    $member = User::factory()->withPreset(Preset::Parent)->create();
    $member->forceFill(['api_access' => true])->save();
    $clientId = OauthFlow::register($this);

    $params = fn () => '/oauth/authorize?'.http_build_query([
        'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => OauthFlow::REDIRECTS['chatgpt'], 'scope' => 'mcp:use', 'state' => 'abc',
        'code_challenge' => OauthAuthorize::pkcePair()['challenge'], 'code_challenge_method' => 'S256', 'resource' => 'https://fh.example/mcp',
    ]);

    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    $sessions = DB::table('sessions')->count();
    $this->actingAs($member)->get($params())->assertOk();
    expect(session()->has('authRequest'))->toBeTrue()->and(session()->has('authToken'))->toBeTrue()
        ->and(DB::table('sessions')->count())->toBeGreaterThan($sessions);
    OauthAuthorize::approve($this, OauthFlow::DEFAULT_SCOPES)->assertStatus(409);
    expect(session()->has('authRequest'))->toBeFalse()->and(session()->has('authToken'))->toBeFalse();

    $this->get($params())->assertOk();
    expect(session()->has('authRequest'))->toBeTrue();
    OauthAuthorize::deny($this);
    expect(session()->has('authRequest'))->toBeFalse()->and(session()->has('authToken'))->toBeFalse();
});
