<?php

namespace App\Api\Capabilities\Wishlist\Groups;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Owner\GroupResource;
use App\Models\User;
use App\Wishlist\Giving\GroupChanges;
use App\Wishlist\Groups\GroupMode;
use App\Wishlist\Groups\GroupQuery;

class UpdateGroup implements CapabilityHandler
{
    public function __construct(private readonly GroupQuery $groups, private readonly GroupChanges $changes) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $group = $this->groups->visibleTo($user, (int) $input['group']) ?? abort(404);
        $name = isset($input['name']) ? trim((string) $input['name']) : null;
        $mode = isset($input['mode']) ? GroupMode::from($input['mode']) : null;

        $this->changes->update($user, $group, $name, $mode, (bool) ($input['confirm_mode_change'] ?? false));

        return GroupResource::forViewer($group->refresh(), $user);
    }
}
