<?php

// REST API rows: real Bearer tokens per role (see EndpointMatrixTest). A valid token works for every signed-in role;
// what a role may DO with it is the role x scope x level matrix of each module.
return [
    'api.api_whoami' => [
        'method' => 'GET',
        'uri' => '/api/v1/me',
        'auth' => 'bearer',
        'scopes' => ['todo:read'],
        'expect' => [
            'guest' => 401, 'admin' => 200, 'parent' => 200, 'child' => 200,
            'grandparent' => 200, 'guestPreset' => 200, 'noGrants' => 200,
        ],
    ],
];
