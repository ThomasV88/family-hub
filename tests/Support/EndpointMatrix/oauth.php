<?php

// Sessionless OAuth discovery and registration (plan 18-06): public for everyone, signed in or not. The registration row
// sends a form body (not JSON), which every role gets the same 400 invalid_client_metadata for; the success paths are in
// RegistrationTest.
$public = fn (int $status) => [
    'guest' => $status, 'admin' => $status, 'parent' => $status, 'child' => $status,
    'grandparent' => $status, 'guestPreset' => $status, 'noGrants' => $status,
];

return [
    'oauth.metadata.protected_resource' => ['method' => 'GET', 'uri' => '/.well-known/oauth-protected-resource', 'expect' => $public(200)],
    'oauth.metadata.protected_resource_mcp' => ['method' => 'GET', 'uri' => '/.well-known/oauth-protected-resource/mcp', 'expect' => $public(200)],
    'oauth.metadata.authorization_server' => ['method' => 'GET', 'uri' => '/.well-known/oauth-authorization-server', 'expect' => $public(200)],
    'oauth.metadata.authorization_server_mcp' => ['method' => 'GET', 'uri' => '/.well-known/oauth-authorization-server/mcp', 'expect' => $public(200)],
    'oauth.register' => ['method' => 'POST', 'uri' => '/oauth/register', 'data' => ['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']], 'expect' => $public(400)],
    'oauth.token' => ['method' => 'POST', 'uri' => '/oauth/token', 'data' => ['grant_type' => 'authorization_code'], 'expect' => $public(400)],
];
