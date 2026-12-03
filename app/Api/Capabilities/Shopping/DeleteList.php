<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\ListService;

class DeleteList implements CapabilityHandler
{
    public function __construct(private readonly ListService $lists) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->lists->delete($user, (int) $input['list']);

        return [];
    }
}
