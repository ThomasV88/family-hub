<?php

/*
 * Phase 18, owned by plan 18-06 (discovery, dynamic registration) and 18-11 (token endpoint).
 * Route names added here are web-only protocol or settings routes, excluded with a reason of at least 15 characters;
 * never family data operations (those are capabilities).
 */
return [
    'excluded' => [
        'oauth.metadata.protected_resource' => 'OAuth discovery/registration protocol endpoint for connecting assistants, not a family data operation',
        'oauth.metadata.protected_resource_mcp' => 'OAuth discovery/registration protocol endpoint for connecting assistants, not a family data operation',
        'oauth.metadata.authorization_server' => 'OAuth discovery/registration protocol endpoint for connecting assistants, not a family data operation',
        'oauth.metadata.authorization_server_mcp' => 'OAuth discovery/registration protocol endpoint for connecting assistants, not a family data operation',
        'oauth.register' => 'OAuth discovery/registration protocol endpoint for connecting assistants, not a family data operation',
        'oauth.token' => 'OAuth token endpoint, protocol only (code and refresh exchange), not a family data operation',
    ],
];
