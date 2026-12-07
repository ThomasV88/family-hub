<?php

namespace App\Api\Capabilities\Todo;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\Capability;
use App\Api\CapabilityList;
use App\Api\Pagination;
use App\Api\Resources\MemberResource;
use App\Api\Resources\Todo\TaskResource;
use App\Tasks\TaskStatus;
use Illuminate\Validation\Rule;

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
            new Capability(
                name: 'todo_get_task',
                module: Module::Todo,
                method: 'GET',
                uri: 'todo/tasks/{task}',
                scopes: ['todo:read'],
                level: AccessLevel::View,
                handler: GetTask::class,
                description: 'Get one to-do task by id; a task the holder may not see is reported as not found.',
                params: ['task' => 'int'],
                resource: TaskResource::class,
                coversReason: 'Single-task read used by agents; the web shows tasks inside todo.index',
                readOnly: true,
                auditIds: ['task' => 'record'],
            ),
            new Capability(
                name: 'todo_list_members',
                module: Module::Todo,
                method: 'GET',
                uri: 'todo/members',
                scopes: ['todo:read'],
                level: AccessLevel::View,
                handler: ListMembers::class,
                description: 'List the members who can be assigned a task (id and name).',
                resource: MemberResource::class,
                coversReason: 'Assignable members for task creation; part of the web board props',
                readOnly: true,
            ),
            new Capability(
                name: 'todo_create_task',
                module: Module::Todo,
                method: 'POST',
                uri: 'todo/tasks',
                scopes: ['todo:write'],
                level: AccessLevel::Edit,
                handler: CreateTask::class,
                description: 'Create a to-do task; only the title is required.',
                rules: TaskInput::rules(),
                resource: TaskResource::class,
                covers: ['todo.tasks.store'],
                successStatus: 201,
            ),
            new Capability(
                name: 'todo_update_task',
                module: Module::Todo,
                method: 'PATCH',
                uri: 'todo/tasks/{task}',
                scopes: ['todo:write'],
                level: AccessLevel::Edit,
                handler: UpdateTask::class,
                description: 'Update a to-do task with the same fields and rules as creating one; the title stays required.',
                rules: TaskInput::rules(),
                params: ['task' => 'int'],
                resource: TaskResource::class,
                covers: ['todo.tasks.update'],
                auditIds: ['task' => 'record'],
            ),
            new Capability(
                name: 'todo_set_task_status',
                module: Module::Todo,
                method: 'POST',
                uri: 'todo/tasks/{task}/status',
                scopes: ['todo:write'],
                level: AccessLevel::Edit,
                handler: SetTaskStatus::class,
                description: 'Set the status of a to-do task; done on a repeating task opens the next occurrence.',
                rules: ['status' => ['required', Rule::enum(TaskStatus::class)]],
                params: ['task' => 'int'],
                resource: TaskResource::class,
                covers: ['todo.tasks.status'],
                auditIds: ['task' => 'record'],
            ),
            new Capability(
                name: 'todo_skip_task',
                module: Module::Todo,
                method: 'POST',
                uri: 'todo/tasks/{task}/skip',
                scopes: ['todo:write'],
                level: AccessLevel::Edit,
                handler: SkipTask::class,
                description: 'Skip the current occurrence of a repeating to-do task.',
                params: ['task' => 'int'],
                resource: TaskResource::class,
                covers: ['todo.tasks.skip'],
                auditIds: ['task' => 'record'],
            ),
            new Capability(
                name: 'todo_delete_task',
                module: Module::Todo,
                method: 'DELETE',
                uri: 'todo/tasks/{task}',
                scopes: ['todo:write'],
                level: AccessLevel::Edit,
                handler: DeleteTask::class,
                description: 'Delete a to-do task; needs the delete grant on the token.',
                params: ['task' => 'int'],
                covers: ['todo.tasks.destroy'],
                destructive: true,
                successStatus: 204,
                auditIds: ['task' => 'record'],
            ),
        ];
    }
}
