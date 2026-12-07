<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Occasions\OccasionAccess;

class DeleteOccasion implements CapabilityHandler
{
    public function __construct(private readonly OccasionAccess $access) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->access->editableCustom($user, (int) $input['occasion'])->delete();

        return [];
    }
}
