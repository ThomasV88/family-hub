<?php

namespace App\Api\Capabilities\Shopping\Catalog;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\Catalog\StoreService;

class DeleteStore implements CapabilityHandler
{
    public function __construct(private readonly StoreService $stores) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->stores->delete($user, (int) $input['store']);

        return [];
    }
}
