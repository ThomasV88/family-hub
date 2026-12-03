<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Owner\OwnWishResource;
use App\Models\User;
use App\Wishlist\Catalog\ListPage;
use App\Wishlist\Groups\GroupAccess;
use App\Wishlist\Groups\GroupQuery;
use App\Wishlist\ViewerContext;
use App\Wishlist\WishlistMembers;

/**
 * The list the caller is the recipient of: their own, one they manage (member), or a gifts-mode group they belong to (group).
 * Any list the caller is not recipient-side of answers 404 here (the giver view is a separate capability).
 */
class GetOwnList implements CapabilityHandler
{
    public function __construct(
        private readonly ListPage $page,
        private readonly GroupQuery $groups,
        private readonly GroupAccess $access,
        private readonly WishlistMembers $members,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        if (isset($input['group'])) {
            $group = $this->groups->find((int) $input['group']);
            if ($group === null || ! $this->access->canView($user, $group) || ! $this->access->isRecipientSide($user, $group)) {
                abort(404);
            }

            return OwnWishResource::listOf($this->page->groupPropsFor($group, $user));
        }

        $ownerId = (int) ($input['member'] ?? $user->id);
        $owner = in_array($ownerId, $this->members->ids($user), true) ? $this->members->findMember($ownerId) : null;
        if ($owner === null || ! ViewerContext::for($user)->isRecipientSideOf($owner->id)) {
            abort(404);
        }

        return OwnWishResource::listOf($this->page->propsFor($owner, $user));
    }
}
