<?php

namespace App\Api\Capabilities\Wishlist\Groups;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Giving\GroupChanges;
use App\Wishlist\Groups\GroupQuery;

class DeleteGroup implements CapabilityHandler
{
    public function __construct(private readonly GroupQuery $groups, private readonly GroupChanges $changes) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $group = $this->groups->visibleTo($user, (int) $input['group']) ?? abort(404);
        $this->changes->delete($user, $group);

        return [];
    }
}
