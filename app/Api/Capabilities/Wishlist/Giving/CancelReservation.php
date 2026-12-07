<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Giving\ReservationService;

class CancelReservation implements CapabilityHandler
{
    public function __construct(private readonly GiverWishes $wishes, private readonly ReservationService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->service->cancel($user, $this->wishes->find($user, (int) $input['wish']));

        return [];
    }
}
