<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Owner\OccasionResource;
use App\Models\User;
use App\Wishlist\Occasions\OccasionsPage;

class ListOccasions implements CapabilityHandler
{
    public function __construct(private readonly OccasionsPage $page) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return OccasionResource::page($this->page->props($user));
    }
}
