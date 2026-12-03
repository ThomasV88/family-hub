<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Http\Requests\Shopping\Quantity;
use App\Models\User;
use App\Shopping\ItemService;

class AddItems implements CapabilityHandler
{
    public function __construct(private readonly ItemService $items) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $rows = array_map(function (array $item) {
            if (array_key_exists('quantity', $item)) {
                $item['quantity'] = Quantity::normalise($item['quantity']);
            }

            return $item;
        }, $input['items']);

        return $this->items->add($user, (int) $input['list'], $rows);
    }
}
