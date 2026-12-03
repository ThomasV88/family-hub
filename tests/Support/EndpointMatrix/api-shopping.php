<?php

use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Shopping\ItemState;

// REST API rows for the Shopping module (real Bearer tokens per role, see EndpointMatrixTest). Statuses are literal on purpose.
// Only the parent has a place on the lists built here: the other editors answer 404 after the module gate, the guest preset
// (view only) answers 403 on every write, admin and noGrants hold no Shopping grant (403).

$sapiList = fn (array $users) => ['list' => ShoppingList::factory()->create(['creator_id' => $users['parent']->id, 'responsible_id' => $users['parent']->id])->id];
$sapiItem = function (array $users) {
    $list = ShoppingList::factory()->create(['creator_id' => $users['parent']->id, 'responsible_id' => $users['parent']->id]);

    return ['list' => $list->id, 'item' => ShoppingItem::factory()->create(['list_id' => $list->id, 'position' => 1])->id];
};
$sapiLocked = function (array $users, ItemState $state) {
    $list = ShoppingList::factory()->locked()->create(['creator_id' => $users['parent']->id, 'responsible_id' => $users['parent']->id]);

    return ['list' => $list->id, 'item' => ShoppingItem::factory()->create(['list_id' => $list->id, 'position' => 1, 'state' => $state])->id];
};

$sapiRead = ['guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200, 'grandparent' => 200, 'guestPreset' => 200, 'noGrants' => 403];
$sapiReadOne = ['guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 404, 'grandparent' => 404, 'guestPreset' => 404, 'noGrants' => 403];
$sapiWriteOne = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 404, 'grandparent' => 404, 'guestPreset' => 403, 'noGrants' => 403];

return [
    'api.shopping_list_lists' => [
        'method' => 'GET',
        'uri' => '/api/v1/shopping/lists',
        'auth' => 'bearer',
        'scopes' => ['shopping:read'],
        'expect' => $sapiRead,
    ],
    'api.shopping_get_list' => [
        'method' => 'GET',
        'uri' => '/api/v1/shopping/lists/{list}',
        'auth' => 'bearer',
        'scopes' => ['shopping:read'],
        'params' => $sapiList,
        'expect' => $sapiReadOne,
    ],
    'api.shopping_create_list' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/lists',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'data' => ['name' => 'Matrix list'],
        'expect' => ['guest' => 401, 'admin' => 403, 'parent' => 201, 'child' => 201, 'grandparent' => 201, 'guestPreset' => 403, 'noGrants' => 403],
    ],
    'api.shopping_update_list' => [
        'method' => 'PATCH',
        'uri' => '/api/v1/shopping/lists/{list}',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => $sapiList,
        'data' => ['name' => 'Renamed'],
        'expect' => $sapiWriteOne(200),
    ],
    'api.shopping_delete_list' => [
        'method' => 'DELETE',
        'uri' => '/api/v1/shopping/lists/{list}',
        'auth' => 'bearer',
        'scopes' => ['shopping:write', 'delete'],
        'params' => $sapiList,
        'expect' => $sapiWriteOne(204),
    ],
    'api.shopping_lock_list' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/lists/{list}/lock',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => fn (array $users) => ['list' => $sapiItem($users)['list']],
        'data' => ['locked' => true],
        'expect' => $sapiWriteOne(200),
    ],
    'api.shopping_finish_list' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/lists/{list}/finish',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => fn (array $users) => ['list' => $sapiLocked($users, ItemState::Bought)['list']],
        'expect' => $sapiWriteOne(200),
    ],
    'api.shopping_copy_list' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/lists/{list}/copy',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => fn (array $users) => ['list' => $sapiItem($users)['list']],
        'data' => ['name' => 'Copy of it', 'keep' => false],
        'expect' => $sapiWriteOne(201),
    ],
    'api.shopping_add_items' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/lists/{list}/items',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => $sapiList,
        'data' => ['items' => [['name' => 'Matrix item', 'quantity' => '1']]],
        'expect' => $sapiWriteOne(200),
    ],
    'api.shopping_update_item' => [
        'method' => 'PATCH',
        'uri' => '/api/v1/shopping/lists/{list}/items/{item}',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => $sapiItem,
        'data' => ['name' => 'Renamed item'],
        'expect' => $sapiWriteOne(200),
    ],
    'api.shopping_set_item_state' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/lists/{list}/items/{item}/state',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => fn (array $users) => $sapiLocked($users, ItemState::Pending),
        'data' => ['state' => 'bought'],
        'expect' => $sapiWriteOne(200),
    ],
    'api.shopping_delete_item' => [
        'method' => 'DELETE',
        'uri' => '/api/v1/shopping/lists/{list}/items/{item}',
        'auth' => 'bearer',
        'scopes' => ['shopping:write', 'delete'],
        'params' => $sapiItem,
        'expect' => $sapiWriteOne(204),
    ],
];
