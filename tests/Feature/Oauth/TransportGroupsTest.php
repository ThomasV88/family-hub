<?php

use App\Mcp\McpAuthChallenge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/*
| The sessionless `oauth` and `mcp` groups (plan 18-01). Probe routes are registered at runtime on the real paths with
| a method the real routes never use (PUT), so they cannot collide with the routes later plans add to routes/oauth.php
| and routes/mcp.php: the challenge and the JSON renderer decide by PATH, not by route.
*/

beforeEach(function () {
    config(['session.driver' => 'database', 'app.url' => 'https://hub.example.test']);

    Route::middleware('mcp')->put('/mcp', fn () => response()->json(['ok' => true]))->middleware('access:public')->name('test.mcp.probe');
    Route::middleware('mcp-public')->delete('/mcp', fn () => response()->json(['ok' => true]))->middleware('access:public')->name('test.mcp.public');
    Route::middleware('oauth')->put('/oauth/token', fn () => response()->json(['ok' => true]))->middleware('access:public')->name('test.oauth.token');
    Route::middleware('oauth')->put('/oauth/register', function () {
        throw new RuntimeException('secret detail that must never leak');
    })->middleware('access:public')->name('test.oauth.boom');
    Route::middleware('oauth')->patch('/oauth/register', function () {
        throw ValidationException::withMessages(['redirect_uris' => 'bad value']);
    })->middleware('access:public')->name('test.oauth.invalid');
    Route::middleware('oauth')->get('/.well-known/probe-meta', fn () => response()->json(['ok' => true], 200, ['Cache-Control' => 'public, max-age=300']))->middleware('access:public')->name('oauth.metadata.test');
    Route::middleware('oauth')->get('/.well-known/probe-plain', fn () => response()->json(['ok' => true]))->middleware('access:public')->name('test.oauth.plain');
    Route::middleware('oauth')->post('/.well-known/post-only', fn () => response()->json(['ok' => true]))->middleware('access:public')->name('test.oauth.postonly');
});

test('an unauthenticated /mcp request is a 401 envelope with the resource_metadata and scope challenge', function () {
    $response = $this->putJson('/mcp')->assertUnauthorized();

    expect($response->json('error.code'))->toBe('unauthenticated')
        ->and($response->headers->get('WWW-Authenticate'))->toBe('Bearer resource_metadata="https://hub.example.test/.well-known/oauth-protected-resource/mcp", scope="mcp:use"');
});

test('a hostile Host header never reaches the challenge', function () {
    $response = $this->putJson('http://evil.example/mcp')->assertUnauthorized();

    expect((string) $response->headers->get('WWW-Authenticate'))->toContain('https://hub.example.test/.well-known/')->not->toContain('evil.example');
});

test('a bearer that is not a valid token adds error="invalid_token"', function () {
    $response = $this->putJson('/mcp', [], ['Authorization' => 'Bearer not-a-jwt'])->assertUnauthorized();

    expect($response->headers->get('WWW-Authenticate'))->toBe('Bearer error="invalid_token", resource_metadata="https://hub.example.test/.well-known/oauth-protected-resource/mcp", scope="mcp:use"');
});

test('the insufficient_scope challenge names the scope and the metadata url', function () {
    expect(McpAuthChallenge::insufficientScope('mcp:use'))->toBe('Bearer error="insufficient_scope", scope="mcp:use", resource_metadata="https://hub.example.test/.well-known/oauth-protected-resource/mcp"');
});

test('the groups set no cookie and write no session row', function () {
    $sessions = DB::table('sessions')->count();

    foreach ([$this->putJson('/mcp'), $this->putJson('/oauth/token'), $this->deleteJson('/mcp')] as $response) {
        expect($response->headers->has('Set-Cookie'))->toBeFalse();
    }

    expect(DB::table('sessions')->count())->toBe($sessions);
});

test('mcp-public answers without a token and stays no-store', function () {
    // Uncached the runtime probe answers 200; with route:cache the real DELETE /mcp route (also on mcp-public) answers 405 first.
    $response = $this->deleteJson('/mcp');

    expect($response->getStatusCode())->toBeIn([200, 405]);
    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

test('an exception on an oauth path is {"error":"server_error"} without message or trace', function () {
    $response = $this->putJson('/oauth/register')->assertStatus(500);

    expect($response->json())->toBe(['error' => 'server_error'])
        ->and($response->getContent())->not->toContain('secret detail');
});

test('a validation failure on an oauth path is 400 invalid_request', function () {
    $response = $this->patchJson('/oauth/register')->assertStatus(400);

    expect($response->json())->toBe(['error' => 'invalid_request'])->and($response->getContent())->not->toContain('bad value');
});

test('a GET on a POST-only oauth route is a JSON 405, never a redirect to /login', function () {
    $response = $this->get('/.well-known/post-only', ['Accept' => 'text/html'])->assertStatus(405);

    expect($response->json('error'))->toBe('invalid_request')->and($response->headers->has('Location'))->toBeFalse();
});

test('unknown paths under the json oauth prefixes are JSON 404s', function () {
    $this->get('/.well-known/does-not-exist', ['Accept' => 'text/html'])->assertNotFound()->assertJson(['error' => 'invalid_request']);
    $this->get('/mcp/nothing', ['Accept' => 'text/html'])->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

test('the oauth limiters answer 429 temporarily_unavailable with Retry-After', function () {
    config(['oauth.dcr.per_minute' => 1]);
    Route::middleware('oauth')->put('/oauth/register/limited', fn () => response()->json(['ok' => true]))->middleware(['access:public', 'throttle:oauth-register'])->name('test.oauth.limited');

    $this->putJson('/oauth/register/limited')->assertOk();
    $response = $this->putJson('/oauth/register/limited')->assertStatus(429);

    expect($response->json())->toBe(['error' => 'temporarily_unavailable'])->and($response->headers->has('Retry-After'))->toBeTrue();
});

test('discovery documents keep their own cache header, everything else is no-store', function () {
    expect((string) $this->getJson('/.well-known/probe-meta')->assertOk()->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=300');
    expect((string) $this->getJson('/.well-known/probe-plain')->assertOk()->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

test('the mcp-transport limiter falls back to the IP when no context is bound', function () {
    config(['api.mcp.transport_per_minute' => 1]);
    Route::middleware('mcp-public')->put('/mcp/limited', fn () => response()->json(['ok' => true]))->middleware(['access:public', 'throttle:mcp-transport'])->name('test.mcp.limited');

    $this->putJson('/mcp/limited')->assertOk();
    $this->putJson('/mcp/limited')->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
});
