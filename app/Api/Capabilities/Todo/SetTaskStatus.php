<?php

namespace App\Api\Capabilities\Todo;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Todo\TaskResource;
use App\Models\User;
use App\Tasks\TaskActions;
use App\Tasks\TaskQuery;
use App\Tasks\TaskStatus;

/** Changes the status like the To-do page; done on a recurring task opens the next occurrence. */
class SetTaskStatus implements CapabilityHandler
{
    public function __construct(private readonly TaskActions $actions, private readonly TaskQuery $tasks) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $task = $this->actions->setStatusAs($user, (int) $input['task'], TaskStatus::from($input['status']));
        $task->unsetRelation('members');

        return ['data' => TaskResource::make($this->tasks->present($user, $task))];
    }
}
