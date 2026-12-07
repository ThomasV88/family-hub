<?php

namespace App\Api\Resources\Shopping;

use App\Api\ApiResource;
use App\Models\ShoppingStore;

/** Explicit allowlist: the stored logo path is never exposed, only whether a logo exists. */
final class StoreResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['id' => 'integer', 'name' => 'string', 'has_image' => 'boolean'];
    }

    /**
     * @param  array<string, mixed>  $row  one row of SettingsPayload::for()['stores']
     * @return array<string, mixed>
     */
    public static function make(array $row): array
    {
        return ['id' => $row['id'], 'name' => $row['name'], 'has_image' => $row['logoVersion'] !== null];
    }

    /** @return array<string, mixed> */
    public static function fromModel(ShoppingStore $store): array
    {
        return ['id' => $store->id, 'name' => $store->name, 'has_image' => $store->logo_path !== null];
    }
}
