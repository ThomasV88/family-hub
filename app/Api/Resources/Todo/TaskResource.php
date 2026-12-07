<?php

namespace App\Api\Resources\Todo;

use App\Api\ApiResource;

final class TaskResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'integer',
            'title' => 'string',
            'notes' => 'string|null',
            'status' => 'string',
            'due' => 'object|null',
            'recurrence' => 'object|null',
            'visibility' => 'string',
            'assignee_ids' => 'array',
            'member_ids' => 'array',
            'completed_at' => 'string|null',
            'abilities' => 'object',
        ];
    }

    /**
     * @param  array<string, mixed>  $t  one row of TaskQuery::board()['tasks']
     * @return array<string, mixed>
     */
    public static function make(array $t): array
    {
        return [
            'id' => $t['id'],
            'title' => $t['title'],
            'notes' => $t['notes'],
            'status' => $t['status'],
            'due' => $t['dueDate'] === null ? null : ['date' => $t['dueDate'], 'time' => $t['dueTime']],
            'recurrence' => $t['recurrence'],
            'visibility' => $t['visibility'],
            'assignee_ids' => $t['assigneeId'] === null ? [] : [$t['assigneeId']],
            'member_ids' => $t['memberIds'],
            'completed_at' => $t['completedAt'],
            'abilities' => $t['abilities'],
        ];
    }
}
