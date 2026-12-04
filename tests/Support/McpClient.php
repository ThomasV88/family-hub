<?php

namespace Tests\Support;

use App\Access\Preset;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * JSON-RPC over the real POST /mcp route (stateless, one request per call, no session). Every call starts from a
 * clean guard and scoped container like a real request. Tests only.
 */
final class McpClient
{
    private int $id = 0;

    public function __construct(private readonly object $test, private readonly string $token) {}

    /**
     * A member (parent preset unless given) connected through OAuth with the scopes: grant row plus a real access token.
     *
     * @param  list<string>  $scopes
     * @return array{0: self, 1: User, 2: string}
     */
    public static function connect(array $scopes = ['mcp:use', 'todo:read', 'todo:write'], ?User $user = null): array
    {
        $user ??= User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
        $user->forceFill(['api_access' => true])->save();
        $client = OauthTokens::client();
        OauthTokens::grant($user, $client, $scopes);
        $token = OauthTokens::mint($user, $client, $scopes);

        return [new self(test(), $token), $user, $token];
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->token, 'Accept' => 'application/json', 'Content-Type' => 'application/json'];
    }

    /** The raw response of one JSON-RPC message. */
    public function send(string $method, array $params = [], array $extraHeaders = [], bool $notification = false): TestResponse
    {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();

        $body = ['jsonrpc' => '2.0', 'method' => $method];
        if ($params !== []) {
            $body['params'] = $params;
        }
        if (! $notification) {
            $body['id'] = ++$this->id;
        }

        return $this->test->call('POST', '/mcp', [], [], [], $this->server($extraHeaders + $this->headers()), json_encode($body));
    }

    /** @return array<string, mixed> decoded JSON-RPC body */
    public function rpc(string $method, array $params = [], array $extraHeaders = []): array
    {
        return $this->send($method, $params, $extraHeaders)->json() ?? [];
    }

    public function initialize(string $version = '2025-11-25'): array
    {
        return $this->rpc('initialize', ['protocolVersion' => $version, 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']]);
    }

    public function notify(string $method = 'notifications/initialized'): TestResponse
    {
        return $this->send($method, [], [], true);
    }

    /** @return list<string> the tool names */
    public function toolNames(): array
    {
        return array_map(fn ($t) => $t['name'], $this->listTools()['result']['tools'] ?? []);
    }

    public function listTools(): array
    {
        return $this->rpc('tools/list');
    }

    public function callTool(string $name, array $arguments = []): array
    {
        return $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
    }

    public function callToolRaw(string $name, array $arguments = []): TestResponse
    {
        return $this->send('tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
    }

    /** @param  array<string, string>  $headers */
    private function server(array $headers): array
    {
        $server = [];
        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $server[in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $key : 'HTTP_'.$key] = $value;
        }

        return $server;
    }
}
