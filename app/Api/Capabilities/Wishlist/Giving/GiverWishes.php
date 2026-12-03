<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\Resources\Wishlist\Giving\GiverWishResource;
use App\Models\User;
use App\Models\Wish;
use App\Wishlist\Giving\GiverWishCard;
use App\Wishlist\Giving\GiverWishQuery;

/** Giver-side wish lookup: the caller's own wish, a recipient-side wish, a hidden wish and an unknown id are one identical 404. */
class GiverWishes
{
    public function __construct(private readonly GiverWishQuery $query, private readonly GiverWishCard $card) {}

    public function find(User $user, int $id): Wish
    {
        return $this->query->giverVisible($user, $id) ?? abort(404);
    }

    /** @return array<string, mixed> */
    public function card(User $user, Wish $wish): array
    {
        return GiverWishResource::make($this->card->forViewer($user, $wish->fresh() ?? $wish));
    }
}
