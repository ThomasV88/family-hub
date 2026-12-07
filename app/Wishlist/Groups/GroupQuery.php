<?php

namespace App\Wishlist\Groups;

use App\Models\User;
use App\Models\WishlistGroup;

/** Wish group lookups. Reservation-blind by design (arch-tested). */
final class GroupQuery
{
    public function __construct(private readonly GroupAccess $access) {}

    public function find(int $id): ?WishlistGroup
    {
        return WishlistGroup::query()->find($id);
    }

    /** The group only for a member; null for a non-member and for an unknown id. */
    public function visibleTo(User $user, int $id): ?WishlistGroup
    {
        $group = $this->find($id);

        return $group !== null && $this->access->isMember($user, $group) ? $group : null;
    }
}
