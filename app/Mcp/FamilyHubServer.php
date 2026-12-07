<?php

namespace App\Mcp;

use Laravel\Mcp\Server;

/**
 * The Family Hub MCP server. Its tools are generated from the capability registry (McpExposure), one CapabilityTool each;
 * which of them a caller sees is decided per request by CapabilityTool::shouldRegister().
 */
class FamilyHubServer extends Server
{
    public int $maxPaginationLength = 100;

    public int $defaultPaginationLength = 100;

    protected string $name = 'Family Hub';

    protected string $instructions = 'Family Hub is the shared family organiser: to-do tasks, shopping lists, recipes, wishlists and, when the member allows it, finances and health records. Use the tools to read and change what the signed-in member may see. Refusals explain themselves; do not retry a refused call unchanged.';

    protected function boot(): void
    {
        $this->version = (string) config('app.version', '1.0');
        $this->tools = array_map(fn ($capability) => new CapabilityTool($capability), McpExposure::capabilities());
    }
}
