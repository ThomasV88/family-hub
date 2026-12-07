<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Giving\CoBuyService;

class WithdrawContribution implements CapabilityHandler
{
    public function __construct(private readonly GiverWishes $wishes, private readonly CoBuyService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->service->leave($user, $this->wishes->find($user, (int) $input['wish']));

        return [];
    }
}
