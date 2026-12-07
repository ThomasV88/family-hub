<?php

namespace App\Api\Resources\Shopping;

use App\Api\ApiResource;
use App\Models\ShoppingCatalogItem;

/** Explicit allowlist: the stored image path is never exposed, only whether a picture exists. */
final class CatalogItemResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['id' => 'integer', 'name' => 'string', 'default_unit_id' => 'integer|null', 'has_image' => 'boolean'];
    }

    /**
     * @param  array<string, mixed>  $row  one row of SettingsPayload::for()['catalog']
     * @return array<string, mixed>
     */
    public static function make(array $row): array
    {
        return ['id' => $row['id'], 'name' => $row['name'], 'default_unit_id' => $row['defaultUnitId'], 'has_image' => $row['imageVersion'] !== null];
    }

    /** @return array<string, mixed> */
    public static function fromModel(ShoppingCatalogItem $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'default_unit_id' => $item->default_unit_id,
            'has_image' => $item->image_path !== null,
        ];
    }
}
