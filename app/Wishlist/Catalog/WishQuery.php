<?php

namespace App\Wishlist\Catalog;

use App\Models\User;
use App\Models\Wish;
use App\Wishlist\ViewerContext;
use App\Wishlist\WishAccess;

/** Owner-side wish lookups. Reservation-blind by design (arch-tested): the giver side lives in Giving\GiverWishQuery. */
final class WishQuery
{
    public function __construct(private readonly WishAccess $access) {}

    public function find(int $id): ?Wish
    {
        return Wish::query()->find($id);
    }

    /**
     * A wish the user sees as recipient side: own wishes, wishes of members they manage and wishes of a gifts-mode
     * group they belong to. Null for everything else and for an unknown id, so callers can answer one identical 404.
     */
    public function ownerSideVisible(User $user, int $id): ?Wish
    {
        if (! $this->access->canView($user)) {
            return null;
        }

        $wish = $this->find($id);

        return $wish !== null && ViewerContext::for($user)->isRecipientSideOfWish($wish) ? $wish : null;
    }
}
