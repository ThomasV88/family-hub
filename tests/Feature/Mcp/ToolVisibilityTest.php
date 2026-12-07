<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\CapabilityRegistry;
use App\Mcp\CapabilityTool;
use App\Mcp\McpExposure;
use App\Models\ModulePermission;
use App\Models\User;
use Tests\Support\McpHarness;

/** @return list<string> the names tools/list would offer to the bound caller */
function mcpvVisible(): array
{
    return array_values(array_map(
        fn (CapabilityTool $t) => $t->name(),
        array_filter(array_map(fn ($c) => new CapabilityTool($c), McpExposure::capabilities()), fn (CapabilityTool $t) => $t->eligibleForRegistration()),
    ));
}

function mcpvParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
}

const MCPV_TODO_READ = ['api_whoami', 'todo_get_task', 'todo_list_members', 'todo_list_tasks'];
const MCPV_TODO_WRITE = ['todo_create_task', 'todo_set_task_status', 'todo_skip_task', 'todo_update_task'];

test('read and write scopes show the todo tools without delete, plus api_whoami', function () {
    McpHarness::as(mcpvParent(), ['mcp:use', 'todo:read', 'todo:write']);

    $visible = mcpvVisible();
    sort($visible);

    expect($visible)->toBe(collect([...MCPV_TODO_READ, ...MCPV_TODO_WRITE])->sort()->values()->all())
        ->and($visible)->not->toContain('todo_delete_task');
});

test('the delete scope adds the destructive tool', function () {
    McpHarness::as(mcpvParent(), ['mcp:use', 'todo:read', 'todo:write', 'delete']);

    expect(mcpvVisible())->toContain('todo_delete_task');
});

test('a member with only view on todo sees the read tools, never the write tools', function () {
    $user = User::factory()->withPreset(Preset::Parent)->create();
    ModulePermission::where('user_id', $user->id)->where('module', 'todo')->update(['level' => AccessLevel::View]);
    McpHarness::as($user, ['mcp:use', 'todo:read', 'todo:write', 'delete']);

    $visible = mcpvVisible();
    sort($visible);

    expect($visible)->toBe(MCPV_TODO_READ);
});

test('finance tools need the scope AND a live finance level', function () {
    $parent = mcpvParent();
    McpHarness::as($parent, ['mcp:use', 'todo:read']);
    expect(array_filter(mcpvVisible(), fn ($n) => str_starts_with($n, 'finance_')))->toBe([]);

    $finance = ['mcp:use', 'finance:read', 'finance:write', 'delete'];
    McpHarness::as($parent, $finance);
    expect(array_filter(mcpvVisible(), fn ($n) => str_starts_with($n, 'finance_')))->toHaveCount(8);

    $child = User::factory()->withPreset(Preset::Child)->create();
    McpHarness::as($child, $finance);
    expect(array_filter(mcpvVisible(), fn ($n) => str_starts_with($n, 'finance_')))->toBe([]);
});

test('a lowered level hides the tools on the very next listing', function () {
    $parent = mcpvParent();
    $ctx = McpHarness::as($parent, ['mcp:use', 'finance:read']);
    expect(mcpvVisible())->toContain('finance_list_accounts');

    ModulePermission::where('user_id', $parent->id)->where('module', 'finance')->update(['level' => AccessLevel::None]);
    McpHarness::refresh($ctx);

    expect(mcpvVisible())->not->toContain('finance_list_accounts');
});

test('the kill switch hides finance and health tools even with scopes and levels', function () {
    $user = User::factory()->withPreset(Preset::Parent)->withGrant(Module::Health, AccessLevel::Edit)->create();
    $ctx = McpHarness::as($user, ['mcp:use', 'todo:read', 'finance:read', 'health:read']);
    expect(mcpvVisible())->toContain('finance_list_accounts', 'health_list_people', 'todo_list_tasks');

    app(ApiAccess::class)->set(User::factory()->admin()->create(), ApiAccessMode::SensitiveOff);
    McpHarness::refresh($ctx);
    $visible = mcpvVisible();

    expect($visible)->toContain('todo_list_tasks')
        ->and(array_filter($visible, fn ($n) => str_starts_with($n, 'finance_') || str_starts_with($n, 'health_')))->toBe([]);
});

test('a secondary module level that is missing hides the tool', function () {
    $user = User::factory()->withPreset(Preset::Parent)->withGrant(Module::Shopping, AccessLevel::View)->create();
    $cap = (new CapabilityRegistry)->find('recipes_add_to_shopping');
    $ctx = McpHarness::as($user, ['mcp:use', ...$cap->requiredScopes()]);

    expect(mcpvVisible())->not->toContain('recipes_add_to_shopping');

    ModulePermission::where('user_id', $user->id)->where('module', 'shopping')->update(['level' => AccessLevel::Edit]);
    McpHarness::refresh($ctx);

    expect(mcpvVisible())->toContain('recipes_add_to_shopping');
});

test('without an authenticated api user nothing is visible', function () {
    expect(mcpvVisible())->toBe([]);
});

test('a hidden tool answers tools/call exactly like an unknown tool, and tools/list matches the visible set', function () {
    McpHarness::as(mcpvParent(), ['mcp:use', 'todo:read']);

    $hidden = McpHarness::rpc('tools/call', ['name' => 'finance_list_accounts', 'arguments' => (object) []]);
    $unknown = McpHarness::rpc('tools/call', ['name' => 'no_such_tool_at_all', 'arguments' => (object) []]);
    $strip = fn (array $r) => [$r['error']['code'] ?? null, preg_replace('/\[[a-z_]+\]/', '[x]', $r['error']['message'] ?? '')];

    expect($strip($hidden))->toBe($strip($unknown))->and($hidden['error']['code'])->toBe(-32602);

    $list = McpHarness::rpc('tools/list');
    $listed = array_column($list['result']['tools'], 'name');
    sort($listed);
    expect($listed)->toBe(collect(MCPV_TODO_READ)->sort()->values()->all());
});
