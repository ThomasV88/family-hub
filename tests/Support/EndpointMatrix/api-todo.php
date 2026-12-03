<?php

// REST API rows for the To-do module (real Bearer tokens per role, see EndpointMatrixTest).
return [
    'api.todo_list_tasks' => [
        'method' => 'GET',
        'uri' => '/api/v1/todo/tasks',
        'auth' => 'bearer',
        'scopes' => ['todo:read'],
        'expect' => [
            'guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200,
            'grandparent' => 200, 'guestPreset' => 200, 'noGrants' => 403,
        ],
    ],
];
