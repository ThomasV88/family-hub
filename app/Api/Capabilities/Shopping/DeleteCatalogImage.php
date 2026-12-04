<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\Catalog\CatalogService;
use App\Shopping\Images\ShoppingImageStore;

class DeleteCatalogImage implements CapabilityHandler
{
    public function __construct(private readonly CatalogService $catalog, private readonly ShoppingImageStore $images) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->images->removeCatalogImage($this->catalog->find((int) $input['item']));

        return [];
    }
}
