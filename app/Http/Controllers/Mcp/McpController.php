<?php

namespace App\Http\Controllers\Mcp;

use App\Api\ApiContext;
use App\Api\ApiDenied;
use App\Api\ApiScopes;
use App\Http\Controllers\Controller;
use App\Mcp\FamilyHubServer;
use App\Mcp\McpAuthChallenge;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Mcp\Server\Transport\HttpTransport;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The stateless MCP endpoint. Only OAuth-connected assistants may use it: their token carries `mcp:use`, which a personal
 * API token can never hold. Every call is audited with via = mcp by the capability runner.
 */
class McpController extends Controller
{
    public function handle(Request $request): SymfonyResponse
    {
        $context = app(ApiContext::class);

        if (! $context->has(ApiScopes::MCP_USE)) {
            throw new ApiDenied('insufficient_scope', ['WWW-Authenticate' => McpAuthChallenge::insufficientScope(ApiScopes::MCP_USE)]);
        }

        ApiContext::bind($context->withVia('mcp'));

        $transport = new HttpTransport($request);
        (new FamilyHubServer($transport))->start();

        return $transport->run();
    }

    /** No SSE stream and no session to close: GET and DELETE are refused. */
    public function notAllowed(): Response
    {
        return response('', 405, ['Allow' => 'POST']);
    }
}
