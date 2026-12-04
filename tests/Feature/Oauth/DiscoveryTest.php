<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['app.url' => 'https://fh.example', 'app.name' => 'Family Hub']));

it('publishes the protected resource document on both paths', function (string $path) {
    $response = $this->getJson($path, ['Host' => 'evil.example'])->assertOk();

    expect($response->json())->toBe([
        'resource' => 'https://fh.example/mcp',
        'authorization_servers' => ['https://fh.example'],
        'scopes_supported' => ['mcp:use'],
        'bearer_methods_supported' => ['header'],
        'resource_name' => 'Family Hub',
    ]);
})->with(['/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp']);

it('publishes the authorization server document on both paths', function (string $path) {
    $response = $this->getJson($path, ['Host' => 'evil.example'])->assertOk();

    expect($response->json())->toBe([
        'issuer' => 'https://fh.example',
        'authorization_endpoint' => 'https://fh.example/oauth/authorize',
        'token_endpoint' => 'https://fh.example/oauth/token',
        'registration_endpoint' => 'https://fh.example/oauth/register',
        'response_types_supported' => ['code'],
        'grant_types_supported' => ['authorization_code', 'refresh_token'],
        'code_challenge_methods_supported' => ['S256'],
        'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
        'scopes_supported' => ['mcp:use'],
    ]);
})->with(['/.well-known/oauth-authorization-server', '/.well-known/oauth-authorization-server/mcp']);

it('is cacheable for five minutes and sets no cookie', function () {
    $response = $this->getJson('/.well-known/oauth-authorization-server')->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=300')
        ->and($response->headers->has('Set-Cookie'))->toBeFalse();
});

it('drops the registration endpoint and refuses registration when dcr is off', function () {
    config(['oauth.dcr.enabled' => false]);

    expect($this->getJson('/.well-known/oauth-authorization-server')->json())->not->toHaveKey('registration_endpoint');
    $this->postJson('/oauth/register', ['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertNotFound();
});

it('answers GET on the registration endpoint with 405 json', function () {
    $this->getJson('/oauth/register')->assertStatus(405)->assertJsonStructure(['error']);
});
