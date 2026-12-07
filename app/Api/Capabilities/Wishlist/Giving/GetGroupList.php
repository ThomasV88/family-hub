<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Giving\GiverWishResource;
use App\Models\User;
use App\Wishlist\Giving\GiverListPage;
use App\Wishlist\Groups\GroupAccess;
use App\Wishlist\Groups\GroupQuery;

/** A group list as a giver: gifts-mode non-members, and members of a shared-mode list. Recipient-side callers get 404. */
class GetGroupList implements CapabilityHandler
{
    public function __construct(private readonly GiverListPage $page, private readonly GroupQuery $groups, private readonly GroupAccess $access) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $group = $this->groups->find((int) $input['group']);
        if ($group === null || ! $this->access->isGiverSide($user, $group)) {
            abort(404);
        }

        return GiverWishResource::listOf($this->page->groupPropsFor($group, $user));
    }
}
