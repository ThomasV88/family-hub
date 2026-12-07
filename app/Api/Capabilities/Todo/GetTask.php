<?php

namespace App\Api\Capabilities\Todo;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Todo\TaskResource;
use App\Models\User;
use App\Tasks\TaskQuery;

/** One task; a hidden task of another member is a 404, the same as an unknown id. */
class GetTask implements CapabilityHandler
{
    public function __construct(private readonly TaskQuery $tasks) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $task = $this->tasks->find($user, (int) $input['task']);
        abort_if($task === null, 404);

        return ['data' => TaskResource::make($this->tasks->present($user, $task))];
    }
}
