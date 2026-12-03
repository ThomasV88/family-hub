<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Owner\OccasionResource;
use App\Models\User;
use App\Models\WishOccasion;

class CreateOccasion implements CapabilityHandler
{
    public function __construct(private readonly OccasionInput $fields) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $occasion = new WishOccasion;
        $this->fields->fill($occasion, $user, $input);
        $occasion->forceFill(['kind' => WishOccasion::CUSTOM, 'created_by_id' => $user->id])->save();

        return OccasionResource::fromModel($occasion, true);
    }
}
