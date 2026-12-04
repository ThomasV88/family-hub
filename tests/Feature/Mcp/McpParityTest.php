<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\Capability;
use App\Api\CapabilityRegistry;
use App\Mcp\McpExposure;
use Tests\Support\Api\FakeHandler;

function mcpAll(): array
{
    return (new CapabilityRegistry)->all();
}

function mcpNames(array $caps): array
{
    return array_map(fn (Capability $c) => $c->name, $caps);
}

test('every capability is exactly one of: an MCP tool or excluded with a reason of at least 20 characters', function () {
    $names = mcpNames(mcpAll());
    $exposed = mcpNames(McpExposure::capabilities());
    $excluded = McpExposure::excluded();

    expect(array_intersect($exposed, array_keys($excluded)))->toBe([], 'both exposed and excluded')
        ->and(array_values(array_diff($names, $exposed, array_keys($excluded))))->toBe([], 'neither exposed nor excluded')
        ->and(array_values(array_diff(array_keys($excluded), $names)))->toBe([], 'stale exclusions')
        ->and(array_values(array_filter(array_keys($excluded), fn ($n) => mb_strlen((string) $excluded[$n]) < 20)))->toBe([], 'reasons that are too short');
});

test('the tool set is the reviewed 64 and health offers only reads and adds/updates of records', function () {
    $exposed = mcpNames(McpExposure::capabilities());
    $health = array_values(array_filter($exposed, fn ($n) => str_starts_with($n, 'health_')));
    sort($health);

    expect($exposed)->toHaveCount(64)
        ->and($health)->toBe([
            'health_create_allergy', 'health_create_medication', 'health_create_vaccination', 'health_create_visit',
            'health_get_document_text', 'health_get_emergency_card', 'health_get_person', 'health_list_documents',
            'health_list_people', 'health_mark_vaccination_given', 'health_search', 'health_update_allergy',
            'health_update_medication', 'health_update_vaccination', 'health_update_visit',
        ]);
});

test('invariant: file, upload, ai, attestation, consent and health delete capabilities are never tools', function () {
    $exposed = mcpNames(McpExposure::capabilities());
    $file = $upload = $ai = $named = $healthDelete = [];

    foreach (mcpAll() as $c) {
        $violation = McpExposure::violation($c);
        $c->responseType === 'file' && $file[] = $c->name;
        $c->throttle === 'ai' && $ai[] = $c->name;
        (str_contains($c->name, '_verify_') || str_contains($c->name, '_ai_') || str_ends_with($c->name, '_consent')) && $named[] = $c->name;
        $c->module === Module::Health && $c->destructive && $healthDelete[] = $c->name;
        if ($violation !== null && str_contains($violation, 'accepts a file')) {
            $upload[] = $c->name;
        }
    }

    expect($file)->not->toBe([])->and($upload)->not->toBe([])->and($ai)->not->toBe([])->and($named)->not->toBe([])->and($healthDelete)->not->toBe([])
        ->and(array_intersect($exposed, $file))->toBe([], 'file capabilities exposed')
        ->and(array_intersect($exposed, $upload))->toBe([], 'upload capabilities exposed')
        ->and(array_intersect($exposed, $ai))->toBe([], 'ai capabilities exposed')
        ->and(array_intersect($exposed, $named))->toBe([], 'verify/ai/consent capabilities exposed')
        ->and(array_intersect($exposed, $healthDelete))->toBe([], 'health deletes exposed');
});

test('exposed tools have unique valid names and descriptions of at most 300 characters', function () {
    $caps = McpExposure::capabilities();
    $names = mcpNames($caps);

    expect($names)->toBe(array_values(array_unique($names)));
    foreach ($caps as $c) {
        expect(strlen($c->name))->toBeLessThanOrEqual(64, $c->name)
            ->and($c->name)->toMatch('/^[a-z0-9_]+$/')
            ->and(mb_strlen($c->description))->toBeLessThanOrEqual(300, $c->name)
            ->and($c->description)->not->toBe('', $c->name);
    }
});

test('the exposure guard throws when an invariant is broken', function () {
    $make = fn (array $over) => new Capability(...[
        'name' => 'todo_fake', 'module' => Module::Todo, 'method' => 'GET', 'uri' => 'x', 'scopes' => ['todo:read'],
        'level' => AccessLevel::View, 'handler' => FakeHandler::class, 'description' => 'test', ...$over,
    ]);

    expect(fn () => McpExposure::capabilities([$make(['responseType' => 'file'])], []))->toThrow(LogicException::class, 'returns a file')
        ->and(fn () => McpExposure::capabilities([$make(['rules' => ['photo' => ['required', 'image']]])], []))->toThrow(LogicException::class, 'accepts a file')
        ->and(fn () => McpExposure::capabilities([$make(['throttle' => 'ai'])], []))->toThrow(LogicException::class, 'AI-throttled')
        ->and(fn () => McpExposure::capabilities([$make(['name' => 'health_verify_thing', 'module' => Module::Health])], []))->toThrow(LogicException::class, 'attestation')
        ->and(fn () => McpExposure::capabilities([$make(['name' => 'health_set_consent', 'module' => Module::Health])], []))->toThrow(LogicException::class, 'consent')
        ->and(fn () => McpExposure::capabilities([$make(['name' => 'health_delete_x', 'module' => Module::Health, 'destructive' => true])], []))->toThrow(LogicException::class, 'destructive health')
        ->and(fn () => McpExposure::capabilities([$make(['name' => 'Bad-Name'])], []))->toThrow(LogicException::class, 'valid tool name')
        ->and(fn () => McpExposure::capabilities([$make(['description' => str_repeat('x', 301)])], []))->toThrow(LogicException::class, '300 characters')
        // Listed in the manifest it is simply not a tool, so the guard does not trip.
        ->and(McpExposure::capabilities([$make(['responseType' => 'file'])], ['todo_fake' => 'binary file, excluded for a test']))->toBe([]);
});
