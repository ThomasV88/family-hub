<?php

namespace Tests\Support;

use App\Api\ApiContext;
use App\Mcp\FamilyHubServer;
use App\Models\ApiGrant;
use App\Models\User;
use Closure;
use Laravel\Mcp\Server\Contracts\Transport;
use Laravel\Passport\Passport;

/**
 * Drives FamilyHubServer in memory (no HTTP route yet): authenticates through Passport::actingAs, binds an ApiContext
 * built on a grant from the phase 17 factory, and speaks JSON-RPC through a capturing transport. Tests only.
 */
final class McpHarness
{
    /** @param  list<string>  $scopes */
    public static function as(User $user, array $scopes): ApiContext
    {
        $grant = ApiGrant::factory()->create(['user_id' => $user->id, 'scopes' => $scopes]);
        $ctx = new ApiContext($grant, 'tid', $scopes, 'personal');
        ApiContext::bind($ctx);
        app('auth')->forgetGuards();
        Passport::actingAs($user, ['mcp:use'], 'api');

        return $ctx;
    }

    /** Re-binds the context after a test cleared the scoped instances (to pick up a changed level). */
    public static function refresh(ApiContext $ctx): void
    {
        app()->forgetScopedInstances();
        ApiContext::bind($ctx);
    }

    /** @return array<string, mixed> the decoded JSON-RPC answer */
    public static function rpc(string $method, array $params = []): array
    {
        $sent = [];
        $transport = new class($sent) implements Transport
        {
            public ?Closure $handler = null;

            public function __construct(public array &$sent) {}

            public function onReceive(Closure $handler): void
            {
                $this->handler = $handler;
            }

            public function send(string $message): void
            {
                $this->sent[] = $message;
            }

            public function run(): never
            {
                throw new \LogicException('not used');
            }

            public function stream(Closure $stream): void {}
        };

        $server = new FamilyHubServer($transport);
        $server->start();
        ($transport->handler)(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]));

        return json_decode($sent[0] ?? '{}', true) ?? [];
    }
}
