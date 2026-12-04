<?php

// The MCP transport (plan 18-07). The generic matrix signs in with a personal token, which can never hold mcp:use:
// a signed-in role is refused 403 insufficient_scope, the guest 401. What an OAuth token may do per role, scope and
// module is proven over real OAuth tokens in tests/Feature/Mcp (McpMatrixTest, ProtocolTest).
// GET and DELETE are 405 for everyone (no SSE stream, no session to close).
$all = fn (int $status) => [
    'guest' => $status, 'admin' => $status, 'parent' => $status, 'child' => $status,
    'grandparent' => $status, 'guestPreset' => $status, 'noGrants' => $status,
];

return [
    'mcp.server' => [
        'method' => 'POST',
        'uri' => '/mcp',
        'auth' => 'bearer',
        'scopes' => ['todo:read'],
        'data' => ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'],
        'expect' => ['guest' => 401] + $all(403),
    ],
    'mcp.not_allowed' => ['method' => 'GET', 'uri' => '/mcp', 'expect' => $all(405)],
];
