<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Giving\CoBuyService;

class CloseCobuy implements CapabilityHandler
{
    public function __construct(private readonly GiverWishes $wishes, private readonly CoBuyService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $wish = $this->wishes->find($user, (int) $input['wish']);
        $this->service->close($user, $wish);

        return $this->wishes->card($user, $wish);
    }
}
