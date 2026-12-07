<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\Catalog\StoreService;
use App\Shopping\Images\ShoppingImageStore;

class DeleteStoreImage implements CapabilityHandler
{
    public function __construct(private readonly StoreService $stores, private readonly ShoppingImageStore $images) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->images->removeStoreLogo($this->stores->find((int) $input['store']));

        return [];
    }
}
