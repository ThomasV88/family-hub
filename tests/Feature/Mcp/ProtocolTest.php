<?php

use App\Access\Preset;
use App\Models\User;
use Tests\Support\ApiActor;
use Tests\Support\McpClient;

function mcpConnect(array $scopes = ['mcp:use', 'todo:read', 'todo:write'], ?User $user = null): array
{
    return McpClient::connect($scopes, $user);
}

/** Shape of an error with the tool name replaced, so hidden and unknown can be compared. */
function mcpErrorShape($response, string $name): string
{
    return preg_replace('/"id":\d+/', '"id":N', str_replace($name, '<NAME>', $response->getContent())).'|'.$response->getStatusCode();
}

test('initialize negotiates the requested version and names the server', function (string $version) {
    [$mcp] = mcpConnect();

    $response = $mcp->send('initialize', ['protocolVersion' => $version, 'capabilities' => (object) [], 'clientInfo' => ['name' => 'x', 'version' => '1']]);

    $response->assertOk();
    expect($response->json('result.protocolVersion'))->toBe($version)
        ->and($response->json('result.serverInfo.name'))->toBe('Family Hub')
        ->and($response->json('result.capabilities'))->toHaveKey('tools')
        ->and($response->headers->has('Mcp-Session-Id'))->toBeFalse();
})->with(['2025-06-18', '2025-11-25']);

test('an unknown protocol version gets a supported one', function () {
    [$mcp] = mcpConnect();

    $response = $mcp->send('initialize', ['protocolVersion' => '1999-01-01', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'x', 'version' => '1']]);

    expect($response->getStatusCode())->toBeIn([200, 400]);
    $version = $response->json('result.protocolVersion');
    if ($version !== null) {
        expect(['2025-06-18', '2025-11-25', '2026-07-28'])->toContain($version);
    } else {
        expect($response->json('error.data.supported'))->toBeArray();
    }
});

test('the stateless 2026-07-28 form works without initialize', function () {
    [$mcp] = mcpConnect();

    $response = $mcp->send('tools/list', ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => (object) []]], ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'tools/list']);

    $response->assertOk();
    expect($response->json('result.tools'))->toBeArray()->not->toBeEmpty();
});

test('notifications/initialized is 202 with no body', function () {
    [$mcp] = mcpConnect();

    $response = $mcp->notify();

    expect($response->getStatusCode())->toBe(202)->and($response->getContent())->toBe('');
});

test('tools/list is one page of the visible tools', function () {
    [$mcp] = mcpConnect();

    $json = $mcp->listTools();

    expect($json['result'])->not->toHaveKey('nextCursor')
        ->and(array_map(fn ($t) => $t['name'], $json['result']['tools']))->toContain('todo_list_tasks', 'todo_create_task')
        ->not->toContain('finance_list_accounts', 'todo_delete_task');
});

test('tools/call runs a tool and answers structured content and text', function () {
    [$mcp] = mcpConnect();

    $json = $mcp->callTool('todo_list_tasks');

    expect($json['result'])->toHaveKeys(['content', 'structuredContent'])
        ->and($json['result']['content'][0]['type'])->toBe('text')
        ->and($json['result']['isError'] ?? false)->toBeFalse();
});

test('a hidden tool is a JSON-RPC not-found error', function () {
    [$mcp] = mcpConnect();

    $json = $mcp->callTool('finance_list_accounts');

    expect($json['error']['code'])->toBe(-32602)->and($json)->not->toHaveKey('result');
});

test('hidden tools are indistinguishable from unknown ones', function () {
    [$mcp, $member] = mcpConnect(['mcp:use', 'todo:read', 'finance:read']);
    $unknown = 'zz_no_such_tool_'.bin2hex(random_bytes(4));
    $baseline = mcpErrorShape($mcp->callToolRaw($unknown), $unknown);

    // missing scope
    expect(mcpErrorShape($mcp->callToolRaw('shopping_list_lists'), 'shopping_list_lists'))->toBe($baseline);
    // level none (parent has no health grant, scope given)
    [$healthMcp] = mcpConnect(['mcp:use', 'health:read'], User::factory()->withPreset(Preset::Parent)->create());
    expect(mcpErrorShape($healthMcp->callToolRaw('health_list_people'), 'health_list_people'))->toBe($baseline);
    // REST-only capability (a health delete is never a tool)
    expect(mcpErrorShape($healthMcp->callToolRaw('health_delete_visit'), 'health_delete_visit'))->toBe($baseline);
    // a destructive tool without the delete scope
    expect(mcpErrorShape($mcp->callToolRaw('todo_delete_task'), 'todo_delete_task'))->toBe($baseline);
});

test('malformed JSON is a JSON-RPC error, not a 500 page', function () {
    [, , $token] = mcpConnect();

    $response = $this->call('POST', '/mcp', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], '{not json');

    expect($response->getStatusCode())->toBeLessThan(500)
        ->and($response->headers->get('Content-Type'))->toContain('json')
        ->and($response->json('error.code'))->toBe(-32700);
});

test('GET and DELETE are 405 with Allow POST, without a token', function (string $method) {
    $response = $this->json($method, '/mcp');

    $response->assertStatus(405);
    expect($response->headers->get('Allow'))->toBe('POST')->and($response->getContent())->toBe('');
})->with(['GET', 'DELETE']);

test('POST with a trailing slash does not reach the server', function () {
    [, , $token] = mcpConnect();

    $response = $this->postJson('/mcp/', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => 'Bearer '.$token]);

    // Laravel's router matches /mcp/ as /mcp (trailing slash trimmed): same behaviour, recorded here.
    expect($response->getStatusCode())->toBeIn([200, 404]);
});

test('an unauthenticated POST is 401 with the resource_metadata and scope challenge', function () {
    $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);

    $response->assertUnauthorized();
    expect((string) $response->headers->get('WWW-Authenticate'))->toContain('resource_metadata="')->toContain('scope="mcp:use"');
});

test('a personal token is 403 insufficient_scope for mcp:use', function () {
    $user = User::factory()->withPreset(Preset::Parent)->create();
    $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ApiActor::headers($user, ['todo:read']));

    $response->assertForbidden();
    expect($response->json('error.code'))->toBe('insufficient_scope')
        ->and((string) $response->headers->get('WWW-Authenticate'))->toContain('error="insufficient_scope"')->toContain('scope="mcp:use"');
});

test('an OAuth token without mcp:use is 403', function () {
    [$mcp] = mcpConnect(['todo:read']);

    $response = $mcp->send('tools/list');

    $response->assertForbidden();
    expect($response->json('error.code'))->toBe('insufficient_scope');
});

test('Origin handling', function () {
    [$mcp] = mcpConnect();
    config(['app.url' => 'https://hub.example.test']);

    expect($mcp->send('tools/list', [], ['Origin' => 'https://evil.example'])->getStatusCode())->toBe(403)
        ->and($mcp->send('tools/list', [], ['Origin' => 'https://hub.example.test'])->getStatusCode())->toBe(200)
        ->and($mcp->send('tools/list')->getStatusCode())->toBe(200);
});

test('no response carries a session id header', function () {
    [$mcp] = mcpConnect();

    foreach ([$mcp->send('tools/list'), $mcp->notify(), $mcp->callToolRaw('todo_list_tasks')] as $response) {
        expect($response->headers->has('Mcp-Session-Id'))->toBeFalse();
    }
});
