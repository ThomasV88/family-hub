<?php

use App\Access\Preset;
use App\Console\Commands\McpToolsCommand;
use App\Mcp\CapabilityTool;
use App\Mcp\McpExposure;
use App\Models\User;
use Tests\Support\McpHarness;

test('the live tool list equals the committed snapshot (descriptions and schemas are frozen)', function () {
    $fixture = json_decode((string) file_get_contents(base_path(McpToolsCommand::FIXTURE)), true);
    $live = json_decode(McpToolsCommand::fixtureJson(), true);

    expect(array_column($fixture, 'name'))->toBe(array_column($live, 'name'))->and($fixture)->toHaveCount(64);
    foreach ($live as $i => $tool) {
        expect($tool)->toBe($fixture[$i], $tool['name'].' differs from tests/Fixtures/mcp-tools.json; run php artisan mcp:tools after a deliberate change');
    }
    expect(McpToolsCommand::fixtureJson())->toBe((string) file_get_contents(base_path(McpToolsCommand::FIXTURE)));
});

test('the documentation is in sync and states the visible count for the default consent ticks', function () {
    $user = User::factory()->withPreset(Preset::Parent)->create();
    McpHarness::as($user, McpToolsCommand::DEFAULT_SCOPES);
    $visible = array_values(array_filter(array_map(fn ($c) => new CapabilityTool($c), McpExposure::capabilities()), fn (CapabilityTool $t) => $t->eligibleForRegistration()));

    expect($visible)->toHaveCount(36)
        ->and(McpToolsCommand::defaultVisible())->toHaveCount(36)
        ->and(file_get_contents(base_path(McpToolsCommand::DOCS)))->toBe(McpToolsCommand::docsMarkdown())
        ->toContain('**36** tools')->toContain('REST-only')->toContain('| `todo_list_tasks` |');
});

test('mcp:tools --check passes when in sync and fails when the snapshot differs', function () {
    $this->artisan('mcp:tools', ['--check' => true])->assertExitCode(0);

    $path = base_path(McpToolsCommand::FIXTURE);
    $original = (string) file_get_contents($path);
    try {
        file_put_contents($path, str_replace('"description": "', '"description": "Changed. ', $original));
        $this->artisan('mcp:tools', ['--check' => true])->assertExitCode(1);
    } finally {
        file_put_contents($path, $original);
    }
    $this->artisan('mcp:tools', ['--check' => true])->assertExitCode(0);
});

test('generating twice gives identical files', function () {
    expect(McpToolsCommand::fixtureJson())->toBe(McpToolsCommand::fixtureJson())
        ->and(McpToolsCommand::docsMarkdown())->toBe(McpToolsCommand::docsMarkdown());
});
