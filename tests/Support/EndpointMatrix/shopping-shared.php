<?php

use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Shopping\ItemState;
use App\Shopping\Share\ShareLinkService;

// The public routes ignore who is signed in: every role, guest included, gets the same answer from a valid token.
$scene = function (array $users, bool $locked, ItemState $state) {
    $factory = ShoppingList::factory()->state(['creator_id' => $users['parent']->id, 'responsible_id' => $users['parent']->id]);
    $list = ($locked ? $factory->locked() : $factory)->create();
    $item = ShoppingItem::factory()->create(['list_id' => $list->id, 'position' => 1, 'state' => $state]);
    $token = ShareLinkService::newToken();
    ShoppingShareLink::factory()->withToken($token)->create(['list_id' => $list->id]);

    return ['token' => $token, 'item' => $item->id];
};

$all = fn (int $status) => array_fill_keys(['guest', 'admin', 'parent', 'child', 'grandparent', 'guestPreset', 'noGrants'], $status);

return [
    'shopping.shared.show' => [
        'method' => 'GET',
        'uri' => '/s/{token}',
        'params' => fn (array $users) => $scene($users, false, ItemState::Pending),
        'expect' => $all(200),
    ],
    'shopping.shared.lock' => [
        'method' => 'PUT',
        'uri' => '/s/{token}/lock',
        'params' => fn (array $users) => $scene($users, false, ItemState::Pending),
        'data' => [],
        'expect' => $all(303),
    ],
    'shopping.shared.items.state' => [
        'method' => 'PUT',
        'uri' => '/s/{token}/items/{item}/state',
        'params' => fn (array $users) => $scene($users, true, ItemState::Pending),
        'data' => ['state' => 'bought'],
        'expect' => $all(303),
    ],
    'shopping.shared.finish' => [
        'method' => 'POST',
        'uri' => '/s/{token}/finish',
        'params' => fn (array $users) => $scene($users, true, ItemState::Bought),
        'data' => [],
        'expect' => $all(303),
    ],
];
