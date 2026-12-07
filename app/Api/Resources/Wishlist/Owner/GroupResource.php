<?php

namespace App\Api\Resources\Wishlist\Owner;

use App\Api\ApiResource;
use App\Models\User;
use App\Models\WishlistGroup;
use App\Wishlist\Groups\GroupAccess;

/** A wish group as members see it: names and flags only, no wish and no reservation data. */
final class GroupResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'integer',
            'name' => 'string',
            'mode' => 'string',
            'is_member' => 'boolean',
            'can_manage' => 'boolean',
            'members' => 'array',
        ];
    }

    /**
     * @param  array<string, mixed>  $g  the `group` block of ListPage::groupPropsFor
     * @return array<string, mixed>
     */
    public static function fromProps(array $g): array
    {
        return [
            'id' => $g['id'],
            'name' => $g['name'],
            'mode' => $g['mode'],
            'is_member' => $g['is_member'],
            'can_manage' => $g['can_manage'],
            'members' => array_map(fn (array $m) => ['id' => $m['id'], 'name' => $m['name']], $g['members']),
        ];
    }

    /** @return array<string, mixed> */
    public static function forViewer(WishlistGroup $group, User $viewer): array
    {
        $access = app(GroupAccess::class);

        return self::fromProps([
            'id' => $group->id,
            'name' => $group->name,
            'mode' => $group->mode->value,
            'is_member' => $access->isMember($viewer, $group),
            'can_manage' => $access->canManage($viewer, $group),
            'members' => $access->members($group),
        ]);
    }
}
