<?php

namespace App\Api\Capabilities\Todo;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Todo\TaskResource;
use App\Models\User;
use App\Tasks\TaskActions;
use App\Tasks\TaskQuery;

/** Skips the current occurrence of a recurring task (422 for a task that does not repeat, as on the web). */
class SkipTask implements CapabilityHandler
{
    public function __construct(private readonly TaskActions $actions, private readonly TaskQuery $tasks) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $task = $this->actions->skipAs($user, (int) $input['task']);
        $task->unsetRelation('members');

        return ['data' => TaskResource::make($this->tasks->present($user, $task))];
    }
}
