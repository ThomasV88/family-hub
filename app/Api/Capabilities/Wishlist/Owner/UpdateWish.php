<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Owner\OwnWishResource;
use App\Models\User;
use App\Wishlist\Catalog\WishService;

class UpdateWish implements CapabilityHandler
{
    public function __construct(private readonly WishService $service, private readonly OwnerWishes $wishes) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $wish = $this->wishes->editable($user, (int) $input['wish']);
        unset($input['wish']);

        return OwnWishResource::fromModel($this->service->update($user, $wish, $this->wishes->clean($input)));
    }
}
