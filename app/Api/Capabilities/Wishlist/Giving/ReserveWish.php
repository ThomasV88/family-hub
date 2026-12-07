<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Giving\ReservationService;

class ReserveWish implements CapabilityHandler
{
    public function __construct(private readonly GiverWishes $wishes, private readonly ReservationService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $wish = $this->wishes->find($user, (int) $input['wish']);
        // Somebody reserved it first: 409, the same state the giver list already shows.
        abort_if($this->service->reserve($user, $wish) !== null, 409);

        return $this->wishes->card($user, $wish);
    }
}
