<?php

namespace App\Api\Capabilities\Shopping\Catalog;

use App\Access\AccessGate;
use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Shopping\CatalogItemResource;
use App\Api\Resources\Shopping\StoreResource;
use App\Api\Resources\Shopping\UnitResource;
use App\Models\User;
use App\Shopping\Queries\SettingsPayload;

/**
 * The catalog, stores and units that Settings > Shopping shows. The web shows them only to holders with Shopping edit
 * (the page and the list pickers), so a View-level holder gets 404 as if the data did not exist.
 */
class ListCatalog implements CapabilityHandler
{
    public function __construct(private readonly AccessGate $gate, private readonly SettingsPayload $payload) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        if (! $this->gate->allows($user, Module::Shopping, AccessLevel::Edit)) {
            throw new ApiDenied('not_found');
        }

        $props = $this->payload->for($user);

        return [
            'data' => [
                'items' => array_map(CatalogItemResource::make(...), $props['catalog']),
                'stores' => array_map(StoreResource::make(...), $props['stores']),
                'units' => array_map(UnitResource::make(...), $props['units']),
            ],
        ];
    }
}
