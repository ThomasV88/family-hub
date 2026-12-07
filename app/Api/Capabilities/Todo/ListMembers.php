<?php

namespace App\Api\Capabilities\Todo;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\MemberResource;
use App\Models\User;
use App\Tasks\TaskQuery;

/** The members who can be assigned a task (those who can open the To-do module): id and name only. */
class ListMembers implements CapabilityHandler
{
    public function __construct(private readonly TaskQuery $tasks) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return ['data' => $this->tasks->assignableMembers()->map(fn (array $m) => MemberResource::make($m))->values()->all()];
    }
}
