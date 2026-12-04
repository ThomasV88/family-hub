<?php

namespace App\Api\Capabilities\Shopping\Catalog;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\Catalog\CatalogService;

class DeleteCatalogItem implements CapabilityHandler
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->catalog->delete($user, (int) $input['item']);

        return [];
    }
}
