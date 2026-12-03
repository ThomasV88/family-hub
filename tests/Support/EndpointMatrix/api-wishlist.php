<?php

use App\Models\Wish;
use App\Models\WishlistGroup;
use App\Models\WishOccasion;
use App\Models\WishReservation;

// REST API rows for the Wishlist module (real Bearer tokens per role, see EndpointMatrixTest). Statuses are literal on purpose.
// Guest preset and noGrants hold no wishlist grant (403), admin holds no module grant (403). Records belong to the parent:
// the other editors are outsiders to them (404 on owner-side writes, 403 where the web answers 403), and they are givers
// on the parent's list (child and grandparent), while the parent is recipient-side of it (404 on every giver capability).

$wapiWish = fn (array $users) => ['wish' => Wish::factory()->create(['owner_id' => $users['parent']->id])->id];
$wapiGroup = fn (array $users) => ['group' => WishlistGroup::factory()->withMembers([$users['parent']])->create()->id];
$wapiSharedGroup = fn (array $users) => ['group' => WishlistGroup::factory()->withMembers([$users['parent'], $users['child']])->create()->id];
$wapiOccasion = fn (array $users) => ['occasion' => WishOccasion::factory()->create(['created_by_id' => $users['parent']->id])->id];
// A wish of the parent with a reservation by a stranger (not any matrix role).
$wapiReserved = function (array $users, bool $open) {
    $wish = Wish::factory()->create(['owner_id' => $users['parent']->id]);
    WishReservation::factory()->when($open, fn ($f) => $f->cobuyOpen())->create(['wish_id' => $wish->id]);

    return ['wish' => $wish->id];
};

$none = ['guest' => 401, 'admin' => 403, 'guestPreset' => 403, 'noGrants' => 403];
$editors = fn (int $parent, int $child, int $grandparent) => $none + ['parent' => $parent, 'child' => $child, 'grandparent' => $grandparent];
$all = fn (int $ok) => $editors($ok, $ok, $ok);
$parentOnly = fn (int $ok, int $other = 404) => $editors($ok, $other, $other);
// Giver capabilities: the parent is the recipient (404), child and grandparent give.
$giver = fn (int $ok, int $parent = 404) => $editors($parent, $ok, $ok);

$row = fn (string $method, string $uri, array $scopes, array $expect, array $extra = []) => [
    'method' => $method, 'uri' => '/api/v1/wishlist/'.$uri, 'auth' => 'bearer', 'scopes' => $scopes, 'expect' => $expect,
] + $extra;

return [
    'api.wishlist_get_own_list' => $row('GET', 'me', ['wishlist:read'], $all(200)),
    'api.wishlist_create_wish' => $row('POST', 'wishes', ['wishlist:write'], $all(201), ['data' => ['title' => 'Matrix wish']]),
    'api.wishlist_update_wish' => $row('PATCH', 'wishes/{wish}', ['wishlist:write'], $parentOnly(200), ['params' => $wapiWish, 'data' => ['title' => 'Changed']]),
    'api.wishlist_delete_wish' => $row('DELETE', 'wishes/{wish}', ['wishlist:write', 'delete'], $parentOnly(204), ['params' => $wapiWish]),
    'api.wishlist_mark_received' => $row('POST', 'wishes/{wish}/received', ['wishlist:write'], $parentOnly(200), ['params' => $wapiWish]),
    'api.wishlist_unmark_received' => $row('DELETE', 'wishes/{wish}/received', ['wishlist:write'], $parentOnly(200), ['params' => $wapiWish]),
    'api.wishlist_create_group' => $row('POST', 'groups', ['wishlist:write'], $all(201), ['data' => ['name' => 'Matrix group', 'mode' => 'gifts']]),
    'api.wishlist_update_group' => $row('PATCH', 'groups/{group}', ['wishlist:write'], $parentOnly(200), ['params' => $wapiGroup, 'data' => ['name' => 'Renamed']]),
    'api.wishlist_delete_group' => $row('DELETE', 'groups/{group}', ['wishlist:write', 'delete'], $parentOnly(204), ['params' => $wapiGroup]),
    'api.wishlist_set_group_members' => $row('PUT', 'groups/{group}/members', ['wishlist:write'], $parentOnly(200), [
        'params' => $wapiGroup,
        'data' => fn (array $users, array $params) => ['member_ids' => [$users['parent']->id]],
    ]),
    // Child and parent are the two members; the grandparent is no member.
    'api.wishlist_leave_group' => $row('DELETE', 'groups/{group}/membership', ['wishlist:write'], $editors(204, 204, 404), ['params' => $wapiSharedGroup]),
    'api.wishlist_list_occasions' => $row('GET', 'occasions', ['wishlist:read'], $all(200)),
    'api.wishlist_create_occasion' => $row('POST', 'occasions', ['wishlist:write'], $all(201), ['data' => ['title' => 'Matrix day', 'date' => '2026-06-01', 'yearly' => true]]),
    'api.wishlist_update_occasion' => $row('PATCH', 'occasions/{occasion}', ['wishlist:write'], $parentOnly(200, 403), [
        'params' => $wapiOccasion, 'data' => ['title' => 'Moved', 'date' => '2026-07-01', 'yearly' => true],
    ]),
    'api.wishlist_delete_occasion' => $row('DELETE', 'occasions/{occasion}', ['wishlist:write', 'delete'], $parentOnly(204, 403), ['params' => $wapiOccasion]),
    'api.wishlist_set_member_dates' => $row('PUT', 'members/{member}/dates', ['wishlist:write'], $parentOnly(200), [
        'params' => fn (array $users) => ['member' => $users['parent']->id], 'data' => ['birth_date' => '1980-02-03'],
    ]),
    'api.wishlist_search_namedays' => $row('GET', 'namedays?calendar=sk&q=Jan', ['wishlist:read'], $all(200)),
    'api.wishlist_get_member_list' => $row('GET', 'members/{member}/list', ['wishlist:read'], $giver(200), ['params' => fn (array $users) => ['member' => $users['parent']->id]]),
    'api.wishlist_get_group_list' => $row('GET', 'groups/{group}/list', ['wishlist:read'], $giver(200), ['params' => $wapiGroup]),
    'api.wishlist_reserve_wish' => $row('POST', 'wishes/{wish}/reservation', ['wishlist:write'], $giver(201), ['params' => $wapiWish]),
    // A reservation held by a stranger: the givers are not its organizer (403), the recipient never learns it exists (404).
    'api.wishlist_cancel_reservation' => $row('DELETE', 'wishes/{wish}/reservation', ['wishlist:write'], $giver(403), ['params' => fn (array $users) => $wapiReserved($users, false)]),
    'api.wishlist_open_cobuy' => $row('POST', 'wishes/{wish}/cobuy', ['wishlist:write'], $giver(403), ['params' => fn (array $users) => $wapiReserved($users, false)]),
    'api.wishlist_close_cobuy' => $row('DELETE', 'wishes/{wish}/cobuy', ['wishlist:write'], $giver(403), ['params' => fn (array $users) => $wapiReserved($users, true)]),
    'api.wishlist_set_contribution' => $row('PUT', 'wishes/{wish}/contribution', ['wishlist:write'], $giver(200), [
        'params' => fn (array $users) => $wapiReserved($users, true), 'data' => ['amount' => '5'],
    ]),
    // The givers hold no share on the stranger's co-buy: nothing to withdraw (404).
    'api.wishlist_withdraw_contribution' => $row('DELETE', 'wishes/{wish}/contribution', ['wishlist:write'], $giver(404), ['params' => fn (array $users) => $wapiReserved($users, true)]),
    'api.wishlist_list_gift_shopping' => $row('GET', 'gift-shopping', ['wishlist:read'], $all(200)),
];
