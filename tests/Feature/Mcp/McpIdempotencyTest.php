<?php

use App\Access\Module;
use App\Access\Preset;
use App\Api\CapabilityRegistry;
use App\Api\Idempotency;
use App\Mcp\CapabilityTool;
use App\Mcp\McpExposure;
use App\Models\AuditEntry;
use App\Models\FinanceAccount;
use App\Models\FinanceTransaction;
use App\Models\Task;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\Support\McpHarness;

function midTool(string $name): CapabilityTool
{
    return new CapabilityTool((new CapabilityRegistry)->find($name) ?? throw new RuntimeException("no capability $name"));
}

/** @return array{error: bool, structured: ?array, text: string} */
function midCall(string $name, array $args): array
{
    $r = midTool($name)->handle(new Request($args));
    if ($r instanceof ResponseFactory) {
        return ['error' => $r->responses()->contains(fn ($x) => $x->isError()), 'structured' => $r->getStructuredContent(), 'text' => (string) $r->responses()->first()->content()];
    }

    return ['error' => $r->isError(), 'structured' => null, 'text' => (string) $r->content()];
}

function midParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
}

test('the schema lists idempotency_key as required exactly for destructive and finance writes, optional for other writes, absent for reads', function () {
    foreach (McpExposure::capabilities() as $c) {
        $schema = midTool($c->name)->inputSchema();
        $props = (array) $schema['properties'];
        $required = $schema['required'] ?? [];
        if ($c->readOnly) {
            expect(array_key_exists('idempotency_key', $props))->toBeFalse($c->name);

            continue;
        }
        expect(array_key_exists('idempotency_key', $props))->toBeTrue($c->name);
        $must = $c->destructive || ($c->module === Module::Finance);
        expect(in_array('idempotency_key', $required, true))->toBe($must, $c->name)
            ->and(Idempotency::requiredForMcp($c))->toBe($must, $c->name);
    }

    foreach (['todo_delete_task', 'shopping_delete_list', 'shopping_delete_item', 'recipes_delete_recipe', 'wishlist_delete_wish', 'finance_create_transaction', 'finance_update_transaction', 'finance_delete_transaction'] as $name) {
        expect(midTool($name)->inputSchema()['required'])->toContain('idempotency_key');
    }
    expect(midTool('todo_create_task')->inputSchema()['required'])->not->toContain('idempotency_key');
});

test('a finance write without a key is refused before anything runs; with a key twice it books once', function () {
    $user = midParent();
    McpHarness::as($user, ['mcp:use', 'finance:read', 'finance:write']);
    $account = FinanceAccount::factory()->withMembers($user)->create();
    $args = ['kind' => 'expense', 'amount' => '12,34', 'booked_on' => '2026-03-05', 'description' => 'Pharmacy', 'account_id' => $account->id];

    $missing = midCall('finance_create_transaction', $args);
    expect($missing['error'])->toBeTrue()
        ->and(json_decode($missing['text'], true)['error']['errors'])->toBe(['idempotency_key.required'])
        ->and(FinanceTransaction::count())->toBe(0);

    $first = midCall('finance_create_transaction', [...$args, 'idempotency_key' => 'fin-key-0001']);
    $second = midCall('finance_create_transaction', [...$args, 'idempotency_key' => 'fin-key-0001']);

    expect($first['error'])->toBeFalse()->and($second['error'])->toBeFalse()
        ->and(FinanceTransaction::count())->toBe(1)
        ->and($second['structured'])->toBe($first['structured']);
});

test('a destructive replay returns the same result and is audited as replayed, without the key in the audit', function () {
    McpHarness::as(midParent(), ['mcp:use', 'todo:read', 'todo:write', 'delete']);
    $created = midCall('todo_create_task', ['title' => 'Milk']);
    $id = $created['structured']['data']['id'];

    $first = midCall('todo_delete_task', ['task' => $id, 'idempotency_key' => 'del-key-0001']);
    $second = midCall('todo_delete_task', ['task' => $id, 'idempotency_key' => 'del-key-0001']);
    $third = midCall('todo_delete_task', ['task' => $id, 'idempotency_key' => 'del-key-0002']);

    $outcomes = AuditEntry::where('event', 'api_call')->orderBy('id')->get()->map(fn ($r) => $r->meta['outcome'])->all();
    expect($first['error'])->toBeFalse()->and($second['error'])->toBeFalse()
        ->and($third['error'])->toBeTrue()
        ->and(Task::find($id))->toBeNull()
        ->and($outcomes)->toBe(['allowed', 'allowed', 'replayed', 'allowed'])
        ->and(json_encode(AuditEntry::where('event', 'api_call')->pluck('meta')))->not->toContain('del-key');
});

test('an optional key on a create replays, and a different argument set conflicts', function () {
    McpHarness::as(midParent(), ['mcp:use', 'todo:write']);

    midCall('todo_create_task', ['title' => 'Milk', 'idempotency_key' => 'create-key-1']);
    midCall('todo_create_task', ['title' => 'Milk', 'idempotency_key' => 'create-key-1']);
    $conflict = midCall('todo_create_task', ['title' => 'Bread', 'idempotency_key' => 'create-key-1']);

    expect(Task::count())->toBe(1)
        ->and(json_decode($conflict['text'], true)['error']['code'])->toBe('idempotency_conflict');
});
