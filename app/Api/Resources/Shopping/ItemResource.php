<?php

namespace App\Api\Resources\Shopping;

use App\Api\ApiResource;
use App\Models\ShoppingItem;

final class ItemResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'integer',
            'name' => 'string',
            'quantity' => 'string',
            'unit_id' => 'integer|null',
            'note' => 'string|null',
            'state' => 'string',
            'catalog_item_id' => 'integer|null',
        ];
    }

    /**
     * @param  array<string, mixed>  $row  one row of ListPayload::show()['items']
     * @return array<string, mixed>
     */
    public static function make(array $row): array
    {
        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'quantity' => $row['quantity'],
            'unit_id' => $row['unitId'],
            'note' => $row['note'],
            'state' => $row['state'],
            'catalog_item_id' => $row['catalogItemId'],
        ];
    }

    /** @return array<string, mixed> */
    public static function fromModel(ShoppingItem $item): array
    {
        return self::make([
            'id' => $item->id,
            'name' => $item->name,
            'quantity' => (string) $item->quantity,
            'unitId' => $item->unit_id,
            'note' => $item->note,
            'state' => $item->state->value,
            'catalogItemId' => $item->catalog_item_id,
        ]);
    }
}
