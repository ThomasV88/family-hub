<?php

namespace App\Api\Capabilities\Wishlist\Images;

use App\Api\ApiFile;
use App\Models\User;
use App\Wishlist\Catalog\WishImageAccess;
use App\Wishlist\Catalog\WishImageStore;
use App\Wishlist\Catalog\WishQuery;
use App\Wishlist\WishAccess;

class DeleteWishImage extends WishImageHandler
{
    public function __construct(WishQuery $wishes, WishImageAccess $imageAccess, WishAccess $access, private readonly WishImageStore $store)
    {
        parent::__construct($wishes, $imageAccess, $access);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->store->remove($this->editable($user, (int) $input['wish']));

        return [];
    }
}
