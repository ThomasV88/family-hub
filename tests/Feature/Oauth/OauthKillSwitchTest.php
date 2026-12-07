<?php

use App\Access\AccessLevel;
use App\Access\ApiAccessGrantService;
use App\Access\Module;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\Tokens\ApiTokenService;
use App\Models\ApiGrant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Notification;
use Tests\Support\McpClient;
use Tests\Support\OauthFlow;

beforeEach(function () {
    Notification::fake();
});

/** The test kernel keeps one cached guard user across requests; a real server starts clean per request. */
function oksNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function oksMember(): User
{
    return User::factory()->withPreset(Preset::Parent)->withGrant(Module::Finance, AccessLevel::View)->withGrant(Module::Health, AccessLevel::View)->create();
}

/** @return array{0: McpClient, 1: array<string, string>, 2: array<string, mixed>} */
function oksConnect($t, User $member, ?array $scopes = null): array
{
    $c = OauthFlow::connect($t, $member, $scopes ?? [...OauthFlow::DEFAULT_SCOPES, 'finance:read', 'health:read']);
    oksNext();

    return [new McpClient($t, $c['access_token']), ['Authorization' => 'Bearer '.$c['access_token'], 'Accept' => 'application/json'], $c];
}

test('the API switched off stops /mcp and REST with 403 api_disabled', function () {
    [$mcp, $rest] = oksConnect($this, oksMember());
    expect($mcp->send('tools/list')->getStatusCode())->toBe(200);
    oksNext();
    $this->getJson('/api/v1/me', $rest)->assertOk();

    app(ApiAccess::class)->set(User::factory()->admin()->create(), ApiAccessMode::Off);

    $response = $mcp->send('tools/list');
    expect($response->getStatusCode())->toBe(403)->and($response->getContent())->toContain('api_disabled');
    oksNext();
    $this->getJson('/api/v1/me', $rest)->assertForbidden()->assertJsonPath('error.code', 'api_disabled');
});

test('sensitive_off hides finance and health on MCP and REST while todo keeps working', function () {
    [$mcp, $rest] = oksConnect($this, oksMember());
    expect($mcp->toolNames())->toContain('finance_list_accounts', 'health_list_people', 'todo_list_tasks');

    app(ApiAccess::class)->set(User::factory()->admin()->create(), ApiAccessMode::SensitiveOff);

    $names = $mcp->toolNames();
    expect($names)->toContain('todo_list_tasks')
        ->and(array_filter($names, fn ($n) => str_starts_with($n, 'finance_') || str_starts_with($n, 'health_')))->toBe([]);
    oksNext();
    $this->getJson('/api/v1/finance/accounts', $rest)->assertForbidden()->assertJsonPath('error.code', 'api_sensitive_disabled');
    oksNext();
    $this->getJson('/api/v1/todo/tasks', $rest)->assertOk();
});

test('the admin disconnect-all on the API access page stops every assistant on the next call', function () {
    $this->withoutMiddleware(PreventRequestForgery::class);
    [$mcp, $rest, $c] = oksConnect($this, oksMember());
    expect($mcp->send('tools/list')->getStatusCode())->toBe(200);

    oksNext();
    app('auth')->shouldUse('web');
    $this->actingAs(User::factory()->admin()->create())->post('/settings/api-access/tokens/revoke-all')->assertStatus(303);
    oksNext();

    expect($mcp->send('tools/list')->getStatusCode())->toBe(401);
    oksNext();
    $this->getJson('/api/v1/me', $rest)->assertUnauthorized();
    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertStatus(400);
});

test('disconnect all from the connected apps page stops every assistant', function () {
    $this->withoutMiddleware(PreventRequestForgery::class);
    [$mcp, $rest] = oksConnect($this, oksMember());

    oksNext();
    app('auth')->shouldUse('web');
    $this->actingAs(User::factory()->admin()->create())->post('/settings/connected-apps/revoke-all')->assertStatus(303);
    oksNext();

    expect($mcp->send('tools/list')->getStatusCode())->toBe(401);
    oksNext();
    $this->getJson('/api/v1/me', $rest)->assertUnauthorized();
});

test('disconnecting through the service (revokeAllOauth) stops the assistant on MCP and REST', function () {
    $member = oksMember();
    [$mcp, $rest] = oksConnect($this, $member);

    expect(app(ApiTokenService::class)->revokeAllOauth(User::factory()->admin()->create()))->toBe(1);

    expect($mcp->send('tools/list')->getStatusCode())->toBe(401);
    oksNext();
    $this->getJson('/api/v1/me', $rest)->assertUnauthorized();
});

test('removing the member API access stops the assistant on MCP and REST', function () {
    $member = oksMember();
    [$mcp, $rest] = oksConnect($this, $member);

    app(ApiAccessGrantService::class)->set(User::factory()->admin()->create(), $member, false);

    expect($mcp->send('tools/list')->getStatusCode())->toBe(401);
    oksNext();
    $this->getJson('/api/v1/me', $rest)->assertUnauthorized();
    expect(ApiGrant::where('kind', 'oauth')->whereNull('revoked_at')->count())->toBe(0);
});

test('demoting an admin who connected an assistant stops it on MCP and REST', function () {
    $admin = User::factory()->admin()->withGrant(Module::Todo, AccessLevel::Edit)->create();
    [$mcp, $rest] = oksConnect($this, $admin, ['todo:read']);
    expect($mcp->send('tools/list')->getStatusCode())->toBe(200);

    $admin->forceFill(['is_admin' => false])->save();

    expect($mcp->send('tools/list')->getStatusCode())->toBe(401);
    oksNext();
    $this->getJson('/api/v1/me', $rest)->assertUnauthorized();
});
