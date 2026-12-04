<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Models\User;
use App\Shopping\Catalog\StoreService;

/** The logo of a store (full or thumb JPEG) as a non-cacheable attachment. No logo or unknown store is a 404. */
class GetStoreImage extends ShoppingImageHandler
{
    public function __construct(private readonly StoreService $stores) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $store = $this->stores->find((int) $input['store']);
        $variant = $this->variant($input);

        return $this->stream($variant === 'thumb' ? $store->logo_thumb_path : $store->logo_path, "store-{$store->id}-{$variant}.jpg");
    }
}
