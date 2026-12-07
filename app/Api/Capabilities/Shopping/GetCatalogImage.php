<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Models\User;
use App\Shopping\Catalog\CatalogService;

/** The picture of a catalog item (full or thumb JPEG) as a non-cacheable attachment. No picture or unknown item is a 404. */
class GetCatalogImage extends ShoppingImageHandler
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $item = $this->catalog->find((int) $input['item']);
        $variant = $this->variant($input);

        return $this->stream($variant === 'thumb' ? $item->thumb_path : $item->image_path, "catalog-{$item->id}-{$variant}.jpg");
    }
}
