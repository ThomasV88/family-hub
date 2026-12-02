<?php

use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;

$open = fn (array $users) => ['list' => ShoppingList::factory()->create(['creator_id' => $users['parent']->id, 'responsible_id' => $users['parent']->id])->id];
$withLink = function (array $users) {
    $list = ShoppingList::factory()->create(['creator_id' => $users['parent']->id, 'responsible_id' => $users['parent']->id]);
    $link = ShoppingShareLink::factory()->create(['list_id' => $list->id]);

    return ['list' => $list->id, 'link' => $link->id];
};

// Parent (creator) only; other editors have no role on the list, the guest preset has no Shopping edit.
$parentOnly = ['guest' => 302, 'admin' => 403, 'parent' => 303, 'child' => 404, 'grandparent' => 404, 'guestPreset' => 403, 'noGrants' => 403];

return [
    'shopping.share-links.store' => [
        'method' => 'POST',
        'uri' => '/shopping/lists/{list}/share-links',
        'params' => $open,
        'data' => ['name' => 'Babka'],
        'expect' => $parentOnly,
    ],
    'shopping.share-links.destroy' => [
        'method' => 'DELETE',
        'uri' => '/shopping/lists/{list}/share-links/{link}',
        'params' => $withLink,
        'expect' => $parentOnly,
    ],
];
