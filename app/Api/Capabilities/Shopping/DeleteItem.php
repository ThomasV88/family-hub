<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\ItemService;

class DeleteItem implements CapabilityHandler
{
    public function __construct(private readonly ItemService $items) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->items->remove($user, (int) $input['list'], (int) $input['item']);

        return [];
    }
}
