<?php

use App\Access\Preset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\McpClient;

test('no /mcp response sets a cookie or writes a session row', function () {
    config(['session.driver' => 'database']);
    [$mcp, , $token] = McpClient::connect();
    $before = DB::table('sessions')->count();

    $responses = [
        $mcp->send('tools/list'),
        $mcp->notify(),
        $mcp->callToolRaw('todo_list_tasks'),
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']),
        $this->get('/mcp'),
        $this->delete('/mcp'),
    ];

    foreach ($responses as $response) {
        expect($response->headers->has('Set-Cookie'))->toBeFalse();
    }
    expect(DB::table('sessions')->count())->toBe($before);
});

test('a web session without a bearer is not authentication on /mcp', function () {
    $user = User::factory()->withPreset(Preset::Parent)->create();

    $response = $this->actingAs($user)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);

    $response->assertUnauthorized();
});

test('a forged laravel_token cookie is not authentication on /mcp', function () {
    $user = User::factory()->withPreset(Preset::Parent)->create();

    $response = $this->withUnencryptedCookie('laravel_token', 'forged.jwt.value')
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);

    $response->assertUnauthorized();
    expect($response->headers->has('Set-Cookie'))->toBeFalse();
});

test('route:cache works with the mcp routes', function () {
    $this->artisan('route:cache')->assertExitCode(0);
    $this->artisan('route:clear');
});
