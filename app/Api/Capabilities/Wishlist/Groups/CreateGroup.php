<?php

namespace App\Api\Capabilities\Wishlist\Groups;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Wishlist\Owner\GroupResource;
use App\Models\User;
use App\Wishlist\Groups\GroupMode;
use App\Wishlist\Groups\GroupService;

/*
 * Group writes live in their own namespace (not Owner): a mode change, a member change or leaving a shared group
 * cancels reservations through the Giving purger, exactly as the web group controllers do.
 */
class CreateGroup implements CapabilityHandler
{
    public function __construct(private readonly GroupService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $group = $this->service->create(
            $user,
            trim((string) $input['name']),
            GroupMode::from($input['mode']),
            array_map('intval', $input['member_ids'] ?? []),
        );

        return GroupResource::forViewer($group, $user);
    }
}
