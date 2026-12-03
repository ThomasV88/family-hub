<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Shopping\ItemResource;
use App\Http\Requests\Shopping\Quantity;
use App\Models\User;
use App\Shopping\ItemService;

class UpdateItem implements CapabilityHandler
{
    public function __construct(private readonly ItemService $items) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $listId = (int) $input['list'];
        $itemId = (int) $input['item'];
        unset($input['list'], $input['item']);
        if (array_key_exists('quantity', $input)) {
            $input['quantity'] = Quantity::normalise($input['quantity']);
        }

        return ItemResource::fromModel($this->items->update($user, $listId, $itemId, $input));
    }
}
