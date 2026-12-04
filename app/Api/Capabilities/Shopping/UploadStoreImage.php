<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\Resources\Shopping\StoreResource;
use App\Models\User;
use App\Shopping\Catalog\StoreService;
use App\Shopping\Images\ShoppingImageStore;

/** Sets the logo of a store through the web rules and ShoppingImageStore (sniffing and re-encoding). Answers the store. */
class UploadStoreImage extends ShoppingImageHandler
{
    public function __construct(private readonly StoreService $stores, private readonly ShoppingImageStore $images) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $store = $this->stores->find((int) $input['store']);
        $this->upload($user, $input, 'store', 'shopping/stores/{store}/image', fn (string $bytes) => $this->images->storeStoreLogo($store, $bytes));

        return StoreResource::fromModel($this->stores->find($store->id));
    }
}
