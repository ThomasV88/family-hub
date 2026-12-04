<?php

namespace App\Api\Capabilities\Shopping\Catalog;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Shopping\CatalogItemResource;
use App\Models\User;
use App\Shopping\Catalog\CatalogService;

class UpdateCatalogItem implements CapabilityHandler
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $item = $this->catalog->update($user, (int) $input['item'], (string) $input['name'], isset($input['default_unit_id']) ? (int) $input['default_unit_id'] : null);

        return CatalogItemResource::fromModel($item);
    }
}
