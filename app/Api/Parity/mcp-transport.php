<?php

/*
 * Phase 18, owned by plan 18-07 (MCP transport).
 * Route names added here are web-only protocol or settings routes, excluded with a reason of at least 15 characters;
 * never family data operations (those are capabilities).
 */
return [
    'excluded' => [
        'mcp.server' => 'The MCP transport itself (JSON-RPC over POST); the tools it serves are the capabilities',
        'mcp.not_allowed' => 'The MCP transport answering 405 for GET and DELETE; no data operation',
    ],
];
