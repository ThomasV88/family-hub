<?php

/*
| OAuth for the MCP server (phase 18). No secrets here.
*/
return [

    // The only scope an OAuth client can request.
    'scope' => 'mcp:use',

    // The protected resource path (appended to APP_URL, never derived from the request).
    'resource_path' => '/mcp',

    /*
    | Redirect URIs a dynamically registered client may use, by platform. `exact` = literal match, `patterns` = full-match
    | regular expressions. The key is the display name source on the consent screen (`name`).
    */
    'platforms' => [
        'chatgpt' => [
            'name' => 'ChatGPT',
            'exact' => ['https://chatgpt.com/connector_platform_oauth_redirect'],
            'patterns' => ['#^https://chatgpt\.com/connector/oauth/[A-Za-z0-9_-]{1,128}$#'],
        ],
        'claude' => [
            'name' => 'Claude',
            'exact' => ['https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback'],
            'patterns' => [],
        ],
        'local' => [
            'name' => 'App on this computer',
            'exact' => [],
            'patterns' => ['#^http://(localhost|127\.0\.0\.1|\[::1\]):[0-9]{1,5}(/[A-Za-z0-9._~/-]{0,200})?$#'],
        ],
    ],

    // Dynamic client registration limits.
    'dcr' => [
        'enabled' => (bool) env('OAUTH_DCR_ENABLED', true),
        'per_minute' => 20,
        'per_hour' => 60,
        'max_pending' => 100,
        'max_redirect_uris' => 5,
        // A DCR client that never completed consent is pruned after about an hour...
        'prune_pending_minutes' => 60,
        // ...but never while younger than this, so a consent in progress is not cut off.
        'pending_grace_minutes' => 5,
    ],

    // A refresh token already used is still accepted for this long (lost response / retry), see the refresh rotation.
    'refresh_grace_seconds' => 10,

    // /oauth/token: per client_id (or IP) and a looser per-IP ceiling.
    'token_per_minute' => 60,
    'token_per_minute_ip' => 300,

];
