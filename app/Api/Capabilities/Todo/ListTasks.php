<?php

namespace App\Api\Capabilities\Todo;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Pagination;
use App\Api\Resources\Todo\TaskResource;
use App\Models\User;
use App\Tasks\TaskQuery;

/** The tasks the To-do page shows for this user (TaskQuery::board), paged. Authorisation is done by the runner. */
class ListTasks implements CapabilityHandler
{
    public function __construct(private readonly TaskQuery $tasks) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $rows = $this->tasks->board($user)['tasks']->map(fn (array $t) => TaskResource::make($t))->all();

        return Pagination::slice($rows, $input['cursor'] ?? null, isset($input['limit']) ? (int) $input['limit'] : null);
    }
}
