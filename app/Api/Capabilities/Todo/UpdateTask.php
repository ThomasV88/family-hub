<?php

namespace App\Api\Capabilities\Todo;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Todo\TaskResource;
use App\Models\User;
use App\Tasks\TaskActions;
use App\Tasks\TaskQuery;

/** Updates a task exactly like the To-do page (TaskActions::updateAs: 404 when hidden, 403 when not editable). */
class UpdateTask implements CapabilityHandler
{
    public function __construct(private readonly TaskActions $actions, private readonly TaskQuery $tasks) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $id = (int) $input['task'];
        unset($input['task']);
        $task = $this->actions->updateAs($user, $id, TaskInput::check($input));
        $task->unsetRelation('members');

        return ['data' => TaskResource::make($this->tasks->present($user, $task))];
    }
}
