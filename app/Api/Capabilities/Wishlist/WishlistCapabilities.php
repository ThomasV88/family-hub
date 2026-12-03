<?php

namespace App\Api\Capabilities\Wishlist;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\Capabilities\Wishlist\Giving\CancelReservation;
use App\Api\Capabilities\Wishlist\Giving\CloseCobuy;
use App\Api\Capabilities\Wishlist\Giving\GetGroupList;
use App\Api\Capabilities\Wishlist\Giving\GetMemberList;
use App\Api\Capabilities\Wishlist\Giving\ListGiftShopping;
use App\Api\Capabilities\Wishlist\Giving\OpenCobuy;
use App\Api\Capabilities\Wishlist\Giving\ReserveWish;
use App\Api\Capabilities\Wishlist\Giving\SetContribution;
use App\Api\Capabilities\Wishlist\Giving\WithdrawContribution;
use App\Api\Capabilities\Wishlist\Groups\CreateGroup;
use App\Api\Capabilities\Wishlist\Groups\DeleteGroup;
use App\Api\Capabilities\Wishlist\Groups\LeaveGroup;
use App\Api\Capabilities\Wishlist\Groups\SetGroupMembers;
use App\Api\Capabilities\Wishlist\Groups\UpdateGroup;
use App\Api\Capabilities\Wishlist\Owner\CreateOccasion;
use App\Api\Capabilities\Wishlist\Owner\CreateWish;
use App\Api\Capabilities\Wishlist\Owner\DeleteOccasion;
use App\Api\Capabilities\Wishlist\Owner\DeleteWish;
use App\Api\Capabilities\Wishlist\Owner\GetOwnList;
use App\Api\Capabilities\Wishlist\Owner\ListOccasions;
use App\Api\Capabilities\Wishlist\Owner\MarkReceived;
use App\Api\Capabilities\Wishlist\Owner\SearchNamedays;
use App\Api\Capabilities\Wishlist\Owner\SetMemberDates;
use App\Api\Capabilities\Wishlist\Owner\UnmarkReceived;
use App\Api\Capabilities\Wishlist\Owner\UpdateOccasion;
use App\Api\Capabilities\Wishlist\Owner\UpdateWish;
use App\Api\Capability;
use App\Api\CapabilityList;
use App\Api\Resources\Wishlist\Giving\GiverWishResource;
use App\Api\Resources\Wishlist\Owner\GroupResource;
use App\Api\Resources\Wishlist\Owner\OccasionResource;
use App\Api\Resources\Wishlist\Owner\OwnWishResource;

/**
 * Wishlist (plan 17-14), split along the privacy boundary of the web module: Owner (and Groups) capabilities never touch
 * reservations, Giving capabilities are the only ones that do and answer 404 for anything the caller may not give to.
 * Images, link previews and the share target are not capabilities (see app/Api/Parity/wishlist.php). Input rules mirror the web FormRequests.
 */
final class WishlistCapabilities implements CapabilityList
{
    /** @return list<Capability> */
    public static function all(): array
    {
        $wishRules = [
            'title' => ['required', 'string', 'max:'.(int) config('wishlist.title_max')],
            'notes' => ['nullable', 'string', 'max:'.(int) config('wishlist.notes_max')],
            'size_notes' => ['nullable', 'string', 'max:'.(int) config('wishlist.size_notes_max')],
            'price' => ['nullable', 'string', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'currency' => ['sometimes', 'in:'.implode(',', (array) config('wishlist.currencies'))],
            'priority' => ['sometimes', 'in:top,love,nice'],
            'urls' => ['sometimes', 'nullable', 'array', 'max:'.(int) config('wishlist.max_urls')],
            'urls.*' => ['array'],
            'urls.*.url' => ['required', 'string', 'max:2048'],
            'urls.*.label' => ['nullable', 'string', 'max:100'],
        ];
        $groupMax = (int) config('wishlist.group_max_members');
        $groupName = ['string', 'min:1', 'max:'.(int) config('wishlist.group_name_max')];
        $modes = 'in:gifts,shared';
        $occasionRules = [
            'title' => ['required', 'string', 'max:100'],
            'date' => ['required', 'string', 'date_format:Y-m-d'],
            'yearly' => ['required', 'boolean'],
            'owner_id' => ['nullable', 'integer'],
        ];
        $wishAudit = ['wish' => 'record'];
        $groupAudit = ['group' => 'record'];
        $occasionAudit = ['occasion' => 'record'];

        return [
            // ---- Owner side: recipient-side, reservation-blind ----
            new Capability(
                name: 'wishlist_get_own_list',
                module: Module::Wishlist,
                method: 'GET',
                uri: 'wishlist/me',
                scopes: ['wishlist:read'],
                level: AccessLevel::View,
                handler: GetOwnList::class,
                description: 'Read a wishlist the holder is the recipient of: their own (default), one they manage (member id) or a gifts-mode group they belong to (group id). Other lists answer 404. Never shows reservations.',
                rules: [
                    'member' => ['sometimes', 'integer', 'prohibits:group'],
                    'group' => ['sometimes', 'integer', 'prohibits:member'],
                ],
                resource: OwnWishResource::class,
                covers: ['wishlist.index'],
                readOnly: true,
            ),
            new Capability(
                name: 'wishlist_create_wish',
                module: Module::Wishlist,
                method: 'POST',
                uri: 'wishlist/wishes',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: CreateWish::class,
                description: 'Add a wish to the holder own list, a managed list (owner_id) or a group list (group_id, never both). Fields: title, notes, size_notes, price, currency, priority top|love|nice, urls[].',
                rules: [
                    ...$wishRules,
                    'owner_id' => ['sometimes', 'nullable', 'integer', 'prohibits:group_id'],
                    'group_id' => ['sometimes', 'nullable', 'integer', 'prohibits:owner_id'],
                ],
                resource: OwnWishResource::class,
                covers: ['wishlist.wishes.store'],
                successStatus: 201,
            ),
            new Capability(
                name: 'wishlist_update_wish',
                module: Module::Wishlist,
                method: 'PATCH',
                uri: 'wishlist/wishes/{wish}',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: UpdateWish::class,
                description: 'Change a wish on a list the holder may edit; only the sent keys change (urls replaces all links). A wish the holder may not edit answers 404.',
                rules: [...$wishRules, 'title' => ['sometimes', ...$wishRules['title']]],
                params: ['wish' => 'int'],
                resource: OwnWishResource::class,
                covers: ['wishlist.wishes.update'],
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_delete_wish',
                module: Module::Wishlist,
                method: 'DELETE',
                uri: 'wishlist/wishes/{wish}',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: DeleteWish::class,
                description: 'Delete a wish from a list the holder may edit. Needs the delete grant on the token.',
                params: ['wish' => 'int'],
                covers: ['wishlist.wishes.destroy'],
                destructive: true,
                successStatus: 204,
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_mark_received',
                module: Module::Wishlist,
                method: 'POST',
                uri: 'wishlist/wishes/{wish}/received',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: MarkReceived::class,
                description: 'Mark a wish as received (moves it to the received section).',
                params: ['wish' => 'int'],
                resource: OwnWishResource::class,
                covers: ['wishlist.wishes.received.store'],
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_unmark_received',
                module: Module::Wishlist,
                method: 'DELETE',
                uri: 'wishlist/wishes/{wish}/received',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: UnmarkReceived::class,
                description: 'Move a received wish back to the open wishes.',
                params: ['wish' => 'int'],
                resource: OwnWishResource::class,
                covers: ['wishlist.wishes.received.destroy'],
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_create_group',
                module: Module::Wishlist,
                method: 'POST',
                uri: 'wishlist/groups',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: CreateGroup::class,
                description: 'Create a group list: name, mode gifts (members receive, others give) or shared (members buy for the group) and optional member_ids. The holder is always a member.',
                rules: [
                    'name' => ['required', ...$groupName],
                    'mode' => ['required', $modes],
                    'member_ids' => ['sometimes', 'nullable', 'array', 'max:'.$groupMax],
                    'member_ids.*' => ['integer', 'distinct'],
                ],
                resource: GroupResource::class,
                covers: ['wishlist.groups.store'],
                successStatus: 201,
            ),
            new Capability(
                name: 'wishlist_update_group',
                module: Module::Wishlist,
                method: 'PATCH',
                uri: 'wishlist/groups/{group}',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: UpdateGroup::class,
                description: 'Rename a group or change its mode. A mode change cancels every reservation on the list and needs confirm_mode_change true. Members only; others get 404.',
                rules: [
                    'name' => ['sometimes', ...$groupName],
                    'mode' => ['sometimes', $modes],
                    'confirm_mode_change' => ['sometimes', 'boolean'],
                ],
                params: ['group' => 'int'],
                resource: GroupResource::class,
                covers: ['wishlist.groups.update'],
                auditIds: $groupAudit,
            ),
            new Capability(
                name: 'wishlist_delete_group',
                module: Module::Wishlist,
                method: 'DELETE',
                uri: 'wishlist/groups/{group}',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: DeleteGroup::class,
                description: 'Delete a group list with all its wishes. Members only. Needs the delete grant on the token.',
                params: ['group' => 'int'],
                covers: ['wishlist.groups.destroy'],
                destructive: true,
                successStatus: 204,
                auditIds: $groupAudit,
            ),
            new Capability(
                name: 'wishlist_set_group_members',
                module: Module::Wishlist,
                method: 'PUT',
                uri: 'wishlist/groups/{group}/members',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: SetGroupMembers::class,
                description: 'Replace the member set of a group (member_ids, must include the holder). Reservations of members who lose or gain the recipient side are cancelled.',
                rules: [
                    'member_ids' => ['required', 'array', 'min:1', 'max:'.$groupMax],
                    'member_ids.*' => ['integer', 'distinct'],
                ],
                params: ['group' => 'int'],
                resource: GroupResource::class,
                covers: ['wishlist.groups.members.update'],
                auditIds: $groupAudit,
            ),
            new Capability(
                name: 'wishlist_leave_group',
                module: Module::Wishlist,
                method: 'DELETE',
                uri: 'wishlist/groups/{group}/membership',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: LeaveGroup::class,
                description: 'Leave a group list (not allowed for the last member). The holder own membership only, so it needs no delete grant.',
                params: ['group' => 'int'],
                covers: ['wishlist.groups.leave'],
                successStatus: 204,
                auditIds: $groupAudit,
            ),
            new Capability(
                name: 'wishlist_list_occasions',
                module: Module::Wishlist,
                method: 'GET',
                uri: 'wishlist/occasions',
                scopes: ['wishlist:read'],
                level: AccessLevel::View,
                handler: ListOccasions::class,
                description: 'The occasions page: upcoming occasions, members with their birthdays and name days, and custom occasions. A birth year is shown only where the web shows it.',
                resource: OccasionResource::class,
                covers: ['wishlist.occasions.index'],
                readOnly: true,
            ),
            new Capability(
                name: 'wishlist_create_occasion',
                module: Module::Wishlist,
                method: 'POST',
                uri: 'wishlist/occasions',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: CreateOccasion::class,
                description: 'Add a custom occasion: title, date (YYYY-MM-DD), yearly (true repeats every year) and optional owner_id of the member it belongs to.',
                rules: $occasionRules,
                resource: OccasionResource::class,
                covers: ['wishlist.occasions.store'],
                successStatus: 201,
            ),
            new Capability(
                name: 'wishlist_update_occasion',
                module: Module::Wishlist,
                method: 'PATCH',
                uri: 'wishlist/occasions/{occasion}',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: UpdateOccasion::class,
                description: 'Change a custom occasion (all fields as on create). Only its creator or an admin may; name-day rows are not custom occasions.',
                rules: $occasionRules,
                params: ['occasion' => 'int'],
                resource: OccasionResource::class,
                covers: ['wishlist.occasions.update'],
                auditIds: $occasionAudit,
            ),
            new Capability(
                name: 'wishlist_delete_occasion',
                module: Module::Wishlist,
                method: 'DELETE',
                uri: 'wishlist/occasions/{occasion}',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: DeleteOccasion::class,
                description: 'Delete a custom occasion the holder may change. Needs the delete grant on the token.',
                params: ['occasion' => 'int'],
                covers: ['wishlist.occasions.destroy'],
                destructive: true,
                successStatus: 204,
                auditIds: $occasionAudit,
            ),
            new Capability(
                name: 'wishlist_set_member_dates',
                module: Module::Wishlist,
                method: 'PUT',
                uri: 'wishlist/members/{member}/dates',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: SetMemberDates::class,
                description: 'Set birth_date (YYYY-MM-DD, null clears) and nameday (calendar sk|pl, name, month, day; null clears) of a member. Self, a designated manager or an admin only; anyone else gets 404.',
                rules: [
                    'birth_date' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
                    'nameday' => ['sometimes', 'nullable', 'array'],
                    'nameday.calendar' => ['required_with:nameday', 'string', 'in:sk,pl'],
                    'nameday.name' => ['required_with:nameday', 'string', 'max:60'],
                    'nameday.month' => ['required_with:nameday', 'integer', 'between:1,12'],
                    'nameday.day' => ['required_with:nameday', 'integer', 'between:1,31'],
                ],
                params: ['member' => 'int'],
                covers: ['wishlist.members.dates.update'],
                auditIds: ['member' => 'record'],
            ),
            new Capability(
                name: 'wishlist_search_namedays',
                module: Module::Wishlist,
                method: 'GET',
                uri: 'wishlist/namedays',
                scopes: ['wishlist:read'],
                level: AccessLevel::View,
                handler: SearchNamedays::class,
                description: 'Search the name-day calendar: calendar sk or pl, q (at least two letters). Answers up to 8 results with name, month and day.',
                rules: ['calendar' => ['required', 'string', 'in:sk,pl'], 'q' => ['nullable', 'string', 'max:40']],
                covers: ['wishlist.namedays.search'],
                readOnly: true,
            ),

            // ---- Giver side: the only capabilities that see or change reservations ----
            new Capability(
                name: 'wishlist_get_member_list',
                module: Module::Wishlist,
                method: 'GET',
                uri: 'wishlist/members/{member}/list',
                scopes: ['wishlist:read'],
                level: AccessLevel::View,
                handler: GetMemberList::class,
                description: 'Another member list as a giver, with reservations and co-buys. The holder own list, a managed list and unknown members answer 404.',
                params: ['member' => 'int'],
                resource: GiverWishResource::class,
                covers: ['wishlist.index'],
                readOnly: true,
                auditIds: ['member' => 'record'],
            ),
            new Capability(
                name: 'wishlist_get_group_list',
                module: Module::Wishlist,
                method: 'GET',
                uri: 'wishlist/groups/{group}/list',
                scopes: ['wishlist:read'],
                level: AccessLevel::View,
                handler: GetGroupList::class,
                description: 'A group list as a giver (gifts-mode non-member, or member of a shared-mode group), with reservations. Recipient-side callers and unknown groups answer 404.',
                params: ['group' => 'int'],
                resource: GiverWishResource::class,
                covers: ['wishlist.index'],
                readOnly: true,
                auditIds: $groupAudit,
            ),
            new Capability(
                name: 'wishlist_reserve_wish',
                module: Module::Wishlist,
                method: 'POST',
                uri: 'wishlist/wishes/{wish}/reservation',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: ReserveWish::class,
                description: 'Reserve a wish on a list the holder gives to. 409 when somebody reserved it first or it was received. Own, hidden and unknown wishes all answer 404.',
                params: ['wish' => 'int'],
                resource: GiverWishResource::class,
                covers: ['wishlist.giving.reserve'],
                successStatus: 201,
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_cancel_reservation',
                module: Module::Wishlist,
                method: 'DELETE',
                uri: 'wishlist/wishes/{wish}/reservation',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: CancelReservation::class,
                description: 'Cancel the holder own reservation (with every contribution to it). Not a destructive delete: it removes only what the holder created.',
                params: ['wish' => 'int'],
                covers: ['wishlist.giving.cancel'],
                successStatus: 204,
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_open_cobuy',
                module: Module::Wishlist,
                method: 'POST',
                uri: 'wishlist/wishes/{wish}/cobuy',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: OpenCobuy::class,
                description: 'Open the co-buy of the holder own reservation so others can join with a share.',
                params: ['wish' => 'int'],
                resource: GiverWishResource::class,
                covers: ['wishlist.giving.cobuy.open'],
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_close_cobuy',
                module: Module::Wishlist,
                method: 'DELETE',
                uri: 'wishlist/wishes/{wish}/cobuy',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: CloseCobuy::class,
                description: 'Close the co-buy of the holder own reservation; existing contributions stay.',
                params: ['wish' => 'int'],
                resource: GiverWishResource::class,
                covers: ['wishlist.giving.cobuy.close'],
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_set_contribution',
                module: Module::Wishlist,
                method: 'PUT',
                uri: 'wishlist/wishes/{wish}/contribution',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: SetContribution::class,
                description: 'Join an open co-buy or change the holder share: amount as a decimal string (comma or point), or null to join without an amount.',
                rules: ['amount' => ['nullable', 'string', 'regex:/^\d{1,9}([.,]\d{1,2})?$/']],
                params: ['wish' => 'int'],
                resource: GiverWishResource::class,
                covers: ['wishlist.giving.contribution.update'],
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_withdraw_contribution',
                module: Module::Wishlist,
                method: 'DELETE',
                uri: 'wishlist/wishes/{wish}/contribution',
                scopes: ['wishlist:write'],
                level: AccessLevel::Edit,
                handler: WithdrawContribution::class,
                description: 'Withdraw the holder own share from a co-buy (the organizer cannot; cancel the reservation instead). Not destructive: it removes only the holder own share.',
                params: ['wish' => 'int'],
                covers: ['wishlist.giving.contribution.destroy'],
                successStatus: 204,
                auditIds: $wishAudit,
            ),
            new Capability(
                name: 'wishlist_list_gift_shopping',
                module: Module::Wishlist,
                method: 'GET',
                uri: 'wishlist/gift-shopping',
                scopes: ['wishlist:read'],
                level: AccessLevel::View,
                handler: ListGiftShopping::class,
                description: 'The holder own gift shopping list: wishes they reserved or share, grouped by recipient or group. Never lists lists the holder receives.',
                resource: GiverWishResource::class,
                covers: ['wishlist.giving.shopping'],
                readOnly: true,
            ),
        ];
    }
}
