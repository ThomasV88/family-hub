<?php

namespace App\Api\Capabilities\Shopping\Catalog;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Shopping\StoreResource;
use App\Models\User;
use App\Shopping\Catalog\StoreService;

class UpdateStore implements CapabilityHandler
{
    public function __construct(private readonly StoreService $stores) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return StoreResource::fromModel($this->stores->update($user, (int) $input['store'], (string) $input['name']));
    }
}
