<?php

use App\Models\Task;

// REST API rows for the To-do module (real Bearer tokens per role, see EndpointMatrixTest). Statuses are literal on purpose.

// A fresh Family task created by and assigned to the parent, per call (delete removes it).
$tapiTask = fn (array $users) => ['task' => Task::factory()->create([
    'creator_id' => $users['parent']->id,
    'assignee_id' => $users['parent']->id,
])->id];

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
    'api.todo_get_task' => [
        'method' => 'GET',
        'uri' => '/api/v1/todo/tasks/{task}',
        'auth' => 'bearer',
        'scopes' => ['todo:read'],
        'params' => $tapiTask,
        'expect' => [
            'guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200,
            'grandparent' => 200, 'guestPreset' => 200, 'noGrants' => 403,
        ],
    ],
    'api.todo_list_members' => [
        'method' => 'GET',
        'uri' => '/api/v1/todo/members',
        'auth' => 'bearer',
        'scopes' => ['todo:read'],
        'expect' => [
            'guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200,
            'grandparent' => 200, 'guestPreset' => 200, 'noGrants' => 403,
        ],
    ],
    'api.todo_create_task' => [
        'method' => 'POST',
        'uri' => '/api/v1/todo/tasks',
        'auth' => 'bearer',
        'scopes' => ['todo:write'],
        'data' => ['title' => 'Matrix task'],
        'expect' => [
            'guest' => 401, 'admin' => 403, 'parent' => 201, 'child' => 201,
            'grandparent' => 201, 'guestPreset' => 403, 'noGrants' => 403,
        ],
    ],
    'api.todo_update_task' => [
        'method' => 'PATCH',
        'uri' => '/api/v1/todo/tasks/{task}',
        'auth' => 'bearer',
        'scopes' => ['todo:write'],
        'params' => $tapiTask,
        'data' => ['title' => 'Changed'],
        'expect' => [
            'guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 403,
            'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403,
        ],
    ],
    'api.todo_set_task_status' => [
        'method' => 'POST',
        'uri' => '/api/v1/todo/tasks/{task}/status',
        'auth' => 'bearer',
        'scopes' => ['todo:write'],
        'params' => $tapiTask,
        'data' => ['status' => 'done'],
        'expect' => [
            'guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200,
            'grandparent' => 200, 'guestPreset' => 403, 'noGrants' => 403,
        ],
    ],
    'api.todo_skip_task' => [
        'method' => 'POST',
        'uri' => '/api/v1/todo/tasks/{task}/skip',
        'auth' => 'bearer',
        'scopes' => ['todo:write'],
        'params' => fn (array $users) => ['task' => Task::factory()->recurring('FREQ=DAILY;INTERVAL=1')->create([
            'creator_id' => $users['parent']->id,
            'assignee_id' => $users['parent']->id,
            'due_date' => now(config('family.timezone'))->addDay()->toDateString(),
        ])->id],
        'expect' => [
            'guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200,
            'grandparent' => 200, 'guestPreset' => 403, 'noGrants' => 403,
        ],
    ],
    'api.todo_delete_task' => [
        'method' => 'DELETE',
        'uri' => '/api/v1/todo/tasks/{task}',
        'auth' => 'bearer',
        'scopes' => ['todo:write', 'delete'],
        'params' => $tapiTask,
        'expect' => [
            'guest' => 401, 'admin' => 403, 'parent' => 204, 'child' => 403,
            'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403,
        ],
    ],
];
