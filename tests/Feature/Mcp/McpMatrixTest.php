<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Mcp\McpExposure;
use App\Models\User;
use Tests\Support\ApiMatrix;
use Tests\Support\McpClient;
use Tests\Support\Roles;

/** One representative read and write tool per module, chosen from the exposed list (asserted below). */
const MCPM_TOOLS = [
    'todo' => ['todo_list_tasks', 'todo_create_task'],
    'shopping' => ['shopping_list_lists', 'shopping_create_list'],
    'recipes' => ['recipes_list_recipes', 'recipes_create_recipe'],
    'wishlist' => ['wishlist_list_occasions', 'wishlist_create_occasion'],
    'finance' => ['finance_list_accounts', 'finance_create_transaction'],
    'health' => ['health_list_people', 'health_create_visit'],
];

/** @return list<string> */
function mcpmScopes(array $modules): array
{
    $scopes = ['mcp:use'];
    foreach ($modules as $module) {
        $scopes[] = $module.':read';
        $scopes[] = $module.':write';
    }

    return $scopes;
}

test('the representative tools are exposed', function () {
    $exposed = array_map(fn ($c) => $c->name, McpExposure::capabilities());

    foreach (MCPM_TOOLS as $pair) {
        expect($exposed)->toContain(...$pair);
    }
});

test('role x module: read tool listed from view, write tool from edit', function (string $role) {
    $user = Roles::make()[$role];
    [$mcp] = McpClient::connect(mcpmScopes(array_keys(MCPM_TOOLS)), $user);

    $names = $mcp->toolNames();

    foreach (MCPM_TOOLS as $module => [$read, $write]) {
        $level = ApiMatrix::level($role, $module);
        expect(in_array($read, $names, true))->toBe($level !== 'none', "$role $read")
            ->and(in_array($write, $names, true))->toBe($level === 'edit', "$role $write");
    }
})->with(ApiMatrix::roles());

test('role x module: calling the read tool is hidden at none and answers data from view', function (string $role) {
    $user = Roles::make()[$role];
    [$mcp] = McpClient::connect(mcpmScopes(array_keys(MCPM_TOOLS)), $user);

    foreach (MCPM_TOOLS as $module => [$read]) {
        $json = $mcp->callTool($read);

        if (ApiMatrix::level($role, $module) === 'none') {
            expect($json['error']['code'] ?? null)->toBe(-32602, "$role $read")->and($json)->not->toHaveKey('result');
        } else {
            expect($json)->toHaveKey('result')
                ->and($json['result']['isError'] ?? false)->toBeFalse("$role $read")
                ->and($json['result'])->toHaveKey('structuredContent');
        }
    }
})->with(ApiMatrix::roles());

test('a token without the module scope never lists the module, even for a role with edit', function () {
    $user = User::factory()->withPreset(Preset::Parent)
        ->withGrant(Module::Health, AccessLevel::Edit)->create();

    foreach (array_keys(MCPM_TOOLS) as $granted) {
        [$mcp] = McpClient::connect(mcpmScopes([$granted]), $user);
        $names = $mcp->toolNames();

        foreach (MCPM_TOOLS as $module => $pair) {
            foreach ($pair as $tool) {
                expect(in_array($tool, $names, true))->toBe($module === $granted, "scope $granted, tool $tool");
            }
        }
    }
});

test('a default-tick token never shows health or finance tools, for every role', function (string $role) {
    $user = Roles::make()[$role];
    // Even a member who holds edit on both sensitive modules: the token's scopes decide.
    foreach ([Module::Finance, Module::Health] as $module) {
        $user->modulePermissions()->updateOrCreate(['module' => $module->value], ['level' => AccessLevel::Edit]);
    }
    [$mcp] = McpClient::connect(mcpmScopes(['todo', 'shopping', 'recipes', 'wishlist']), $user);

    $names = $mcp->toolNames();

    expect(array_filter($names, fn ($n) => str_starts_with($n, 'health_') || str_starts_with($n, 'finance_')))->toBe([]);
})->with(ApiMatrix::roles());

test('the visible tool count of a parent with the default ticks matches docs/api/mcp-tools.md', function () {
    $docs = file_get_contents(base_path('docs/api/mcp-tools.md'));
    preg_match('/default consent ticks[^*]*\*\*(\d+)\*\* tools/', $docs, $m);
    [$mcp] = McpClient::connect(mcpmScopes(['todo', 'shopping', 'recipes', 'wishlist']), Roles::make()['parent']);

    expect((int) ($m[1] ?? -1))->toBeGreaterThan(0)->and(count($mcp->toolNames()))->toBe((int) $m[1]);
});
