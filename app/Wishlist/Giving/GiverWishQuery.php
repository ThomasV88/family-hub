<?php

namespace App\Wishlist\Giving;

use App\Models\User;
use App\Models\Wish;

/** Giver-side wish lookups: a wish the user may reserve or contribute to, nothing else. */
final class GiverWishQuery
{
    public function __construct(private readonly GivingGuard $guard) {}

    /** Null for the user's own wish, a recipient-side wish, a hidden wish and an unknown id: one identical 404 for the API. */
    public function giverVisible(User $giver, int $id): ?Wish
    {
        $wish = Wish::query()->find($id);

        return $wish !== null && $this->guard->canGive($giver, $wish) ? $wish : null;
    }
}
