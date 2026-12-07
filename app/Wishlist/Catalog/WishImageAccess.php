<?php

namespace App\Wishlist\Catalog;

use App\Models\User;
use App\Models\Wish;
use App\Wishlist\Groups\GroupAccess;
use App\Wishlist\Groups\GroupQuery;
use App\Wishlist\ViewerContext;
use App\Wishlist\WishlistMembers;

/**
 * Who may see a wish picture. Same visibility as the list: the owner must be a visible list for the viewer,
 * and received wishes are recipient-side only. Used by the web picture route and by the API
 * (wishlist_get_wish_image), so both decide identically.
 */
class WishImageAccess
{
    public function __construct(
        private readonly WishlistMembers $members,
        private readonly GroupQuery $groupQuery,
        private readonly GroupAccess $groups,
    ) {}

    public function canSee(User $viewer, Wish $wish): bool
    {
        if ($wish->group_id !== null) {
            $group = $this->groupQuery->find($wish->group_id);

            return $group !== null
                && $this->groups->canView($viewer, $group)
                && ($wish->received_at === null || $this->groups->isMember($viewer, $group));
        }

        return in_array($wish->owner_id, $this->members->ids($viewer), true)
            && ($wish->received_at === null || ViewerContext::for($viewer)->isRecipientSideOf($wish->owner_id));
    }
}
