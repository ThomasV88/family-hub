<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Owner\OccasionResource;
use App\Models\User;
use App\Wishlist\Occasions\OccasionAccess;

class UpdateOccasion implements CapabilityHandler
{
    public function __construct(private readonly OccasionInput $fields, private readonly OccasionAccess $access) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $occasion = $this->access->editableCustom($user, (int) $input['occasion']);
        $this->fields->fill($occasion, $user, $input);
        $occasion->save();

        return OccasionResource::fromModel($occasion->refresh(), true);
    }
}
