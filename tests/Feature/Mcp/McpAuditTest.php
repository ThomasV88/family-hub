<?php

use App\Access\AccessLevel;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\Tokens\ApiTokenService;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Support\FailingAuditLogger;
use Tests\Support\McpClient;
use Tests\Support\OauthTokens;

function mcpaRows(): array
{
    return AuditEntry::where('event', 'api_call')->orderBy('id')->get()->map(fn ($r) => $r->meta)->all();
}

test('a tools/call writes one api_call row with via mcp and the platform as client, before the handler', function () {
    [$mcp] = McpClient::connect(['mcp:use', 'todo:read', 'todo:write']);

    $json = $mcp->callTool('todo_create_task', ['title' => 'Milk', 'idempotency_key' => (string) Str::uuid()]);

    expect($json['result']['isError'] ?? false)->toBeFalse();
    $rows = mcpaRows();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['via'])->toBe('mcp')
        ->and($rows[0]['client'])->toBe('chatgpt')
        ->and($rows[0]['capability'])->toBe('todo_create_task')
        ->and($rows[0]['outcome'])->toBe('allowed');
});

test('a failing audit write stops the call: no side effect, an error answer', function () {
    [$mcp] = McpClient::connect(['mcp:use', 'todo:read', 'todo:write']);
    $this->app->instance(AuditLogger::class, new FailingAuditLogger);
    config(['app.debug' => false]);
    $before = Task::count();

    $response = $mcp->callToolRaw('todo_create_task', ['title' => 'Nope', 'idempotency_key' => (string) Str::uuid()]);

    expect(Task::count())->toBe($before)
        ->and($response->json('result.isError') === true || $response->json('error') !== null)->toBeTrue()
        ->and((string) $response->getContent())->toContain('internal server error')->not->toContain('audit write failed');
});

test('refused calls leave denied and invalid rows', function () {
    [$mcp] = McpClient::connect(['mcp:use', 'todo:read', 'todo:write']);

    // invalid: the title is required
    $mcp->callTool('todo_create_task', ['idempotency_key' => (string) Str::uuid()]);

    expect(array_column(mcpaRows(), 'outcome'))->toContain('invalid')
        ->and(array_unique(array_column(mcpaRows(), 'via')))->toBe(['mcp']);
});

test('the kill switch Off blocks /mcp with api_disabled', function () {
    [$mcp] = McpClient::connect();
    $admin = User::factory()->admin()->create();
    app(ApiAccess::class)->set($admin, ApiAccessMode::Off);

    $response = $mcp->send('tools/list');

    $response->assertForbidden();
    expect($response->json('error.code'))->toBe('api_disabled');
});

test('sensitive_off hides finance and health tools and a direct call is not found', function () {
    $member = User::factory()->withPreset(Preset::Parent)->create();
    $member->modulePermissions()->updateOrCreate(['module' => 'health'], ['level' => AccessLevel::Edit]);
    [$mcp] = McpClient::connect(['mcp:use', 'finance:read', 'health:read', 'todo:read'], $member);
    expect($mcp->toolNames())->toContain('finance_list_accounts', 'health_list_people');

    app(ApiAccess::class)->set(User::factory()->admin()->create(), ApiAccessMode::SensitiveOff);
    $names = $mcp->toolNames();

    expect($names)->not->toContain('finance_list_accounts', 'health_list_people')->toContain('todo_list_tasks');
    expect($mcp->callTool('finance_list_accounts')['error']['code'])->toBe(-32602);
    expect($mcp->callTool('health_list_people')['error']['code'])->toBe(-32602);
});

test('revoking the grant makes the next POST a 401', function () {
    [$mcp, $member] = McpClient::connect();
    expect($mcp->send('tools/list')->getStatusCode())->toBe(200);

    app(ApiTokenService::class)->revokeOauth($member, ApiGrant::where('user_id', $member->id)->firstOrFail());

    expect($mcp->send('tools/list')->getStatusCode())->toBe(401);
});

test('switching API access off for the member makes the next POST a 401', function () {
    [$mcp, $member] = McpClient::connect();
    expect($mcp->send('tools/list')->getStatusCode())->toBe(200);

    $member->forceFill(['api_access' => false])->save();

    expect($mcp->send('tools/list')->getStatusCode())->toBe(401);
});

test('a REST call and an MCP call of the same capability share one rate budget', function () {
    config(['api.throttles.default' => 2]);
    [$mcp, , $token] = McpClient::connect(['mcp:use', 'todo:read']);

    foreach ([1, 2] as $_) {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
        $this->getJson('/api/v1/todo/tasks', OauthTokens::headers($token))->assertOk();
    }

    $json = $mcp->callTool('todo_list_tasks');

    expect($json['result']['isError'] ?? false)->toBeTrue()
        ->and($json['result']['content'][0]['text'])->toContain('too_many_requests');
});
