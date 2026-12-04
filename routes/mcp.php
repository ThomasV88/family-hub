<?php

use App\Http\Controllers\Mcp\McpController;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Middleware\ReorderJsonAccept;
use Laravel\Mcp\Server\Middleware\ValidateMcpHeaders;
use Laravel\Mcp\Server\Middleware\ValidateOrigin;

/*
| The MCP transport (plan 18-07): stateless Streamable HTTP, POST JSON only, no SSE, no session, no cookie.
| Own named, access-ruled routes (never Mcp::web()), so route:cache works and every route carries a rule.
| Each route picks the `mcp` group (bearer authenticated) or `mcp-public` (no auth, for the 405 answers) itself.
| Rule: every route is named, carries an `access:` rule and is never a closure.
*/
Route::post('/mcp', [McpController::class, 'handle'])
    ->name('mcp.server')
    ->middleware(['mcp', 'access:bearer', ValidateOrigin::class, ReorderJsonAccept::class, ValidateMcpHeaders::class, 'throttle:mcp-transport']);

Route::match(['GET', 'DELETE'], '/mcp', [McpController::class, 'notAllowed'])
    ->name('mcp.not_allowed')
    ->middleware(['mcp-public', 'access:public']);
