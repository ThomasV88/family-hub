<?php

namespace App\Api\Capabilities\Todo;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Tasks\TaskActions;

/** Deletes a task like the To-do page (TaskActions::deleteAs). The runner demands the delete grant first. */
class DeleteTask implements CapabilityHandler
{
    public function __construct(private readonly TaskActions $actions) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->actions->deleteAs($user, (int) $input['task']);

        return [];
    }
}
