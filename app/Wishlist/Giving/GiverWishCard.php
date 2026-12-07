<?php

namespace App\Wishlist\Giving;

use App\Models\User;
use App\Models\Wish;
use App\Models\WishReservation;
use App\Wishlist\Catalog\WishPresenter;

/** One wish as a giver sees it (wish fields plus the reservation block), for API answers that return the changed wish. */
final class GiverWishCard
{
    public function __construct(private readonly WishPresenter $wishes, private readonly ReservationPresenter $reservations) {}

    /** @return array<string, mixed> */
    public function forViewer(User $viewer, Wish $wish): array
    {
        $wish->loadMissing('urls');
        if ($wish->group_id !== null) {
            $wish->loadMissing('receivedBy:id,name');
        }
        $reservation = WishReservation::query()->where('wish_id', $wish->id)
            ->with(['user:id,name', 'contributions.user:id,name'])->first();

        $row = $this->wishes->present($wish);
        $row['reservation'] = $this->reservations->present($reservation, $viewer);

        return $row;
    }
}
