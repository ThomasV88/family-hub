<?php

use App\Audit\AuditEvent;
use App\Models\AuditEntry;
use App\Models\OauthClientProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Client;

uses(RefreshDatabase::class);

function register(array $body): TestResponse
{
    return test()->postJson('/oauth/register', $body);
}

it('registers a public client for each platform', function (string $uri, string $name) {
    $response = register(['redirect_uris' => [$uri], 'client_name' => 'Your Bank', 'client_secret' => 'x', 'grant_types' => ['password']])->assertCreated();

    expect($response->json())->toMatchArray([
        'redirect_uris' => [$uri], 'token_endpoint_auth_method' => 'none',
        'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'client_name' => $name,
    ])->not->toHaveKey('client_secret')
        ->and($response->getContent())->not->toContain('Your Bank');

    $profile = OauthClientProfile::query()->findOrFail($response->json('client_id'));
    expect($profile->display_name)->toBe($name)->and($profile->source)->toBe('dcr')
        ->and(Client::query()->findOrFail($profile->client_id)->secret)->toBeNull();
})->with([
    ['https://chatgpt.com/connector/oauth/abc', 'ChatGPT'],
    ['https://claude.ai/api/mcp/auth_callback', 'Claude'],
    ['http://127.0.0.1:4455/cb', 'App on this computer'],
]);

it('refuses off-allowlist redirect uris without creating a client', function (array $uris) {
    register(['redirect_uris' => $uris])->assertStatus(400)->assertJson(['error' => 'invalid_redirect_uri']);
    expect(OauthClientProfile::query()->count())->toBe(0);
})->with([
    'evil host' => [['https://chatgpt.com.evil.example/connector/oauth/x']],
    'query' => [['https://claude.ai/api/mcp/auth_callback?x=1']],
    'mixed platforms' => [['https://claude.ai/api/mcp/auth_callback', 'https://chatgpt.com/connector_platform_oauth_redirect']],
    'six uris' => [array_fill(0, 6, 'https://claude.ai/api/mcp/auth_callback')],
    'empty list' => [[]],
    'non string' => [[['x']]],
]);

it('refuses a confidential auth method and a non-json body', function () {
    register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'], 'token_endpoint_auth_method' => 'client_secret_basic'])
        ->assertStatus(400)->assertJson(['error' => 'invalid_client_metadata']);
    $this->post('/oauth/register', ['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']], ['Accept' => 'application/json'])
        ->assertStatus(400)->assertJson(['error' => 'invalid_client_metadata']);
    expect(OauthClientProfile::query()->count())->toBe(0);
});

it('records an audit row with no actor and no uri', function () {
    register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertCreated();

    $row = AuditEntry::query()->where('event', AuditEvent::OauthClientRegistered->value)->firstOrFail();
    expect($row->actor_id)->toBeNull()->and($row->meta)->toHaveKeys(['client', 'platform', 'source'])
        ->and(json_encode($row->meta))->not->toContain('claude.ai');
});

it('rate limits one ip', function () {
    RateLimiter::clear('oauth-register:127.0.0.1');
    config(['oauth.dcr.per_minute' => 3, 'oauth.dcr.per_hour' => 1000, 'oauth.dcr.max_pending' => 1000]);
    foreach (range(1, 3) as $i) {
        register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertCreated();
    }
    register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertStatus(429)->assertJson(['error' => 'temporarily_unavailable']);
});

it('caps registrations per hour with a bounded Retry-After', function () {
    config(['oauth.dcr.per_hour' => 2, 'oauth.dcr.max_pending' => 1000]);
    register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertCreated();
    register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertCreated();
    OauthClientProfile::query()->update(['registered_at' => now()->subMinutes(50)]);

    $response = register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertStatus(429)->assertJson(['error' => 'temporarily_unavailable']);
    $retry = (int) $response->headers->get('Retry-After');
    expect($retry)->toBeGreaterThan(500)->toBeLessThanOrEqual(600);
});

it('caps pending clients and frees the cap once they are pruned', function () {
    config(['oauth.dcr.max_pending' => 2, 'oauth.dcr.per_hour' => 1000]);
    register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertCreated();
    register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertCreated();

    $response = register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertStatus(429);
    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(3600);

    $this->travel(61)->minutes();
    $this->artisan('oauth:prune-clients')->assertSuccessful();
    register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertCreated();
});
