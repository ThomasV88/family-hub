<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Owner\OwnWishResource;
use App\Models\User;
use App\Wishlist\Catalog\WishService;
use App\Wishlist\WishAccess;

class CreateWish implements CapabilityHandler
{
    public function __construct(private readonly WishService $service, private readonly WishAccess $access, private readonly OwnerWishes $wishes) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $data = $this->wishes->clean($input);
        if (($data['group_id'] ?? null) !== null) {
            $groupId = (int) $data['group_id'];
            abort_unless($this->access->canEditGroup($user, $groupId), 403);

            return OwnWishResource::fromModel($this->service->createForGroup($user, $groupId, $data));
        }
        $owner = (int) ($data['owner_id'] ?? $user->id);
        abort_unless($this->access->canEditList($user, $owner), 403);

        return OwnWishResource::fromModel($this->service->create($user, $owner, $data));
    }
}
