<?php

namespace App\Api\Capabilities\Todo;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\Capability;
use App\Api\CapabilityList;
use App\Api\Pagination;
use App\Api\Resources\Todo\TaskResource;

final class TodoCapabilities implements CapabilityList
{
    /** @return list<Capability> */
    public static function all(): array
    {
        return [
            new Capability(
                name: 'todo_list_tasks',
                module: Module::Todo,
                method: 'GET',
                uri: 'todo/tasks',
                scopes: ['todo:read'],
                level: AccessLevel::View,
                handler: ListTasks::class,
                description: 'List the to-do tasks the holder can see (open tasks and those completed in the last 30 days), oldest first, with cursor pagination (limit 1-100, default 25).',
                rules: Pagination::rules(),
                resource: TaskResource::class,
                covers: ['todo.index'],
                readOnly: true,
            ),
        ];
    }
}
