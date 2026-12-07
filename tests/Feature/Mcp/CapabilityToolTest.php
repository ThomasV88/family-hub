<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\ApiContext;
use App\Api\Capability;
use App\Api\CapabilityRegistry;
use App\Api\CapabilityRunner;
use App\Audit\AuditLogger;
use App\Mcp\CapabilityTool;
use App\Mcp\McpExposure;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Tests\Support\Api\BigTextHandler;
use Tests\Support\Api\FakeHandler;
use Tests\Support\ApiActor;
use Tests\Support\FailingAuditLogger;
use Tests\Support\McpHarness;

beforeEach(fn () => FakeHandler::reset());

function mcpTool(string $name): CapabilityTool
{
    return new CapabilityTool((new CapabilityRegistry)->find($name) ?? throw new RuntimeException("no capability $name"));
}

/** @return array{error: bool, structured: ?array, text: string} */
function mcpOut(Response|ResponseFactory $r): array
{
    if ($r instanceof ResponseFactory) {
        return ['error' => $r->responses()->contains(fn ($x) => $x->isError()), 'structured' => $r->getStructuredContent(), 'text' => (string) $r->responses()->first()->content()];
    }

    return ['error' => $r->isError(), 'structured' => null, 'text' => (string) $r->content()];
}

function mcpCall(CapabilityTool $tool, array $args = []): array
{
    return mcpOut($tool->handle(new Request($args)));
}

function mcpParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
}

test('toArray has the published shape for a write tool', function () {
    $a = mcpTool('todo_create_task')->toArray();

    expect(array_keys($a))->toBe(['name', 'title', 'description', 'inputSchema', 'outputSchema', 'annotations'])
        ->and($a['name'])->toBe('todo_create_task')->and($a['title'])->toBe('Todo create task')
        ->and($a['inputSchema']['type'])->toBe('object')
        ->and($a['inputSchema']['additionalProperties'])->toBeFalse()
        ->and($a['inputSchema']['required'])->toContain('title')
        ->and((array) $a['inputSchema']['properties'])->toHaveKey('title')
        ->and($a['annotations'])->toBe(['title' => 'Todo create task', 'readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]);
});

test('route params are required typed properties, a read tool is read-only and idempotent, a delete is destructive', function () {
    $get = mcpTool('todo_get_task')->toArray();
    $del = mcpTool('todo_delete_task')->toArray();

    expect(((array) $get['inputSchema']['properties'])['task'])->toBe(['type' => 'integer'])
        ->and($get['inputSchema']['required'])->toContain('task')
        ->and($get['annotations']['readOnlyHint'])->toBeTrue()->and($get['annotations']['idempotentHint'])->toBeTrue()
        ->and($del['annotations']['destructiveHint'])->toBeTrue()->and($del['annotations']['readOnlyHint'])->toBeFalse();
});

test('an empty input still has a properties object, a list has data and next_cursor, a 204 has no outputSchema', function () {
    $whoami = mcpTool('api_whoami')->toArray();
    $list = mcpTool('todo_list_tasks')->toArray();
    $delete = mcpTool('todo_delete_task')->toArray();

    expect(json_encode($whoami['inputSchema']))->toContain('"properties":{}')
        ->and($list['outputSchema']['properties'])->toHaveKeys(['data', 'next_cursor'])
        ->and($list['outputSchema']['properties']['data']['type'])->toBe('array')
        ->and(json_encode($list['outputSchema']))->not->toContain('$ref')
        ->and($delete)->not->toHaveKey('outputSchema')
        ->and(mcpTool('health_get_document_text')->toArray()['outputSchema']['properties']['data']['properties'])->toHaveKey('truncated');
});

test('every exposed tool serialises with name, description, schemas and all four hints', function () {
    foreach (McpExposure::capabilities() as $c) {
        $a = (new CapabilityTool($c))->toArray();
        expect($a['inputSchema']['additionalProperties'])->toBeFalse($c->name)
            ->and($a['annotations'])->toHaveKeys(['title', 'readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint'])
            ->and($a['annotations']['openWorldHint'])->toBeFalse();
    }
});

test('a read call returns structuredContent equal to the REST body and a text copy', function () {
    $user = mcpParent();
    $ctx = McpHarness::as($user, ['mcp:use', 'todo:read', 'todo:write']);
    mcpCall(mcpTool('todo_create_task'), ['title' => 'Milk']);

    $out = mcpCall(mcpTool('todo_list_tasks'));
    $rest = app(CapabilityRunner::class)->run((new CapabilityRegistry)->find('todo_list_tasks'), $user, $ctx, [], []);

    expect($out['error'])->toBeFalse()
        ->and($out['structured'])->toBe($rest['body'])
        ->and($out['structured']['data'])->toHaveCount(1)
        ->and(json_decode($out['text'], true))->toBe($rest['body']);
});

test('a refused call is an isError result carrying the ApiDenied envelope', function () {
    McpHarness::as(mcpParent(), ['mcp:use', 'todo:read']);

    $denied = mcpCall(mcpTool('todo_create_task'), ['title' => 'Milk']);
    $missing = mcpCall(mcpTool('todo_get_task'), ['task' => 999999]);
    $invalid = mcpCall(mcpTool('todo_list_tasks'), ['limit' => 'many']);

    expect($denied['error'])->toBeTrue()->and(json_decode($denied['text'], true)['error']['code'])->toBe('insufficient_scope')
        ->and(json_decode($denied['text'], true)['error']['message'])->not->toBe('')
        ->and($missing['error'])->toBeTrue()->and(json_decode($missing['text'], true)['error']['code'])->toBe('not_found')
        ->and($invalid['error'])->toBeTrue()->and(json_decode($invalid['text'], true)['error']['code'])->toBe('validation_failed');
});

test('a 204 style success answers ok', function () {
    McpHarness::as(mcpParent(), ['mcp:use', 'todo:read', 'todo:write', 'delete']);
    $created = mcpCall(mcpTool('todo_create_task'), ['title' => 'Milk']);
    $id = $created['structured']['data']['id'];

    $out = mcpCall(mcpTool('todo_delete_task'), ['task' => $id, 'idempotency_key' => 'delete-key-0001']);

    expect($out)->toBe(['error' => false, 'structured' => null, 'text' => 'ok']);
});

test('the audit row says via mcp and is written before the handler; a failing audit stops the handler', function () {
    $user = mcpParent();
    McpHarness::as($user, ['mcp:use', 'todo:read']);
    mcpCall(mcpTool('todo_list_tasks'));

    $row = AuditEntry::where('event', 'api_call')->sole();
    expect($row->meta)->toMatchArray(['via' => 'mcp', 'capability' => 'todo_list_tasks', 'outcome' => 'allowed']);

    $cap = new Capability(name: 'todo_list_tasks', module: Module::Todo, method: 'GET', uri: 'tasks', scopes: ['todo:read'], level: AccessLevel::View, handler: FakeHandler::class, description: 'test');
    $this->app->instance(AuditLogger::class, new FailingAuditLogger);
    app()->forgetScopedInstances();
    ApiContext::bind(new ApiContext(ApiGrant::first(), 'tid', ['mcp:use', 'todo:read']));

    expect(fn () => (new CapabilityTool($cap))->handle(new Request))->toThrow(RuntimeException::class, 'audit write failed');
    expect(FakeHandler::$runs)->toBe(0);
});

test('REST and MCP share one rate budget per grant', function () {
    $user = mcpParent();
    $headers = ApiActor::headers($user, ['todo:read']);
    for ($i = 0; $i < 120; $i++) {
        expect($this->getJson('/api/v1/me', $headers)->status())->toBe(200);
    }
    $grant = ApiGrant::where('user_id', $user->id)->latest('id')->firstOrFail();
    app('auth')->forgetGuards();
    McpHarness::as($user, ['mcp:use', 'todo:read']);
    ApiContext::bind(new ApiContext($grant, 'tid', ['mcp:use', 'todo:read']));

    $out = mcpCall(mcpTool('todo_list_tasks'));
    $body = json_decode($out['text'], true);

    expect($out['error'])->toBeTrue()
        ->and($body['error']['code'])->toBe('too_many_requests')
        ->and($body['error']['details']['retry_after'])->toBeInt()->toBeGreaterThan(0);
});

test('an oversized result is refused with an actionable too_large error', function () {
    $user = mcpParent();
    McpHarness::as($user, ['mcp:use', 'todo:read', 'todo:write']);
    foreach (range(1, 8) as $i) {
        mcpCall(mcpTool('todo_create_task'), ['title' => "Task number $i with a title"]);
    }
    config(['api.mcp.max_result_bytes' => 300]);

    $out = mcpCall(mcpTool('todo_list_tasks'));
    [$json] = explode("\n", $out['text'], 2);
    $body = json_decode($json, true);

    expect($out['error'])->toBeTrue()
        ->and($body['error']['code'])->toBe('validation_failed')
        ->and($body['error']['errors'])->toBe(['result.too_large'])
        ->and($out['text'])->toContain('smaller limit');
});

test('an oversized document text is cut at a UTF-8 boundary and flagged, any other oversized tool is refused', function () {
    $user = User::factory()->withPreset(Preset::Parent)->withGrant(Module::Health, AccessLevel::Edit)->create(['locale' => 'en']);
    McpHarness::as($user, ['mcp:use', 'health:read', 'health:documents']);
    config(['api.mcp.max_result_bytes' => 4000]);
    $make = fn (string $name) => new CapabilityTool(new Capability(
        name: $name, module: Module::Health, method: 'GET', uri: 'x', scopes: ['health:read', 'health:documents'], level: AccessLevel::View,
        handler: BigTextHandler::class, description: 'test', readOnly: true, throttle: 'sensitive',
    ));

    $text = mcpOut($make('health_get_document_text')->handle(new Request));
    $other = mcpOut($make('health_other_big_thing')->handle(new Request));
    $json = json_encode($text['structured'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    expect($text['error'])->toBeFalse()
        ->and($text['structured']['data']['truncated'])->toBeTrue()
        ->and(strlen($json))->toBeLessThanOrEqual(4000)
        ->and(mb_check_encoding($json, 'UTF-8'))->toBeTrue()
        ->and($text['structured']['data']['pages'][0]['text'])->toStartWith('Příliš')
        ->and($other['error'])->toBeTrue()->and($other['text'])->toContain('result.too_large');
});
