<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\Resources\Shopping\CatalogItemResource;
use App\Models\User;
use App\Shopping\Catalog\CatalogService;
use App\Shopping\Images\ShoppingImageStore;

/** Sets the picture of a catalog item through the web rules and ShoppingImageStore (sniffing and re-encoding). Answers the item. */
class UploadCatalogImage extends ShoppingImageHandler
{
    public function __construct(private readonly CatalogService $catalog, private readonly ShoppingImageStore $images) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $item = $this->catalog->find((int) $input['item']);
        $this->upload($user, $input, 'item', 'shopping/catalog/{item}/image', fn (string $bytes) => $this->images->storeCatalogImage($item, $bytes));

        return CatalogItemResource::fromModel($this->catalog->find($item->id));
    }
}
