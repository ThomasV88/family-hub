<?php

// The OAuth consent endpoints (plan 18-08). The matrix sends no client and no consent session, so the controller answers
// 400 (our own error page) to everyone who may reach it; the happy paths are in AuthorizeTest. Approve and deny need
// API access (the access:api rule): only the admin of the matrix has it, everybody else is 403, a guest goes to sign in.
$noApi = ['parent' => 403, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];

return [
    'oauth.authorize' => [
        'method' => 'GET',
        'uri' => '/oauth/authorize',
        'expect' => ['guest' => 400, 'admin' => 400, 'parent' => 400, 'child' => 400, 'grandparent' => 400, 'guestPreset' => 400, 'noGrants' => 400],
    ],
    'oauth.authorize.approve' => [
        'method' => 'POST',
        'uri' => '/oauth/authorize',
        'data' => ['auth_token' => 'none', 'scopes' => ['todo:read']],
        'expect' => ['guest' => 302, 'admin' => 400] + $noApi,
    ],
    'oauth.authorize.deny' => [
        'method' => 'DELETE',
        'uri' => '/oauth/authorize',
        'expect' => ['guest' => 302, 'admin' => 400] + $noApi,
    ],
];
