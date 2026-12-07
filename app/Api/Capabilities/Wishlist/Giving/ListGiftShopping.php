<?php

namespace App\Api\Capabilities\Wishlist\Giving;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Giving\GiverWishResource;
use App\Models\User;
use App\Wishlist\Giving\ShoppingSummary;
use App\Wishlist\ViewerContext;

class ListGiftShopping implements CapabilityHandler
{
    public function __construct(private readonly ShoppingSummary $summary) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return GiverWishResource::shopping($this->summary->forViewer(ViewerContext::for($user)));
    }
}
