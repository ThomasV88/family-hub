<?php

use App\Models\ShoppingCatalogItem;
use App\Models\ShoppingStore;

// Names are unique per call because the same row runs once per role and duplicates are refused.
// REST API rows for the shopping catalog and stores (plan 17-22), real Bearer tokens per role. Statuses are literal on purpose.
// Every member with Shopping edit (parent, child, grandparent) works on the shared catalog; the guest preset is view only
// (writes 403, the catalog list 404 like the web page's absence); admin and noGrants hold no Shopping grant (403).

$scatItem = fn (array $users) => ['item' => ShoppingCatalogItem::factory()->create()->id];
$scatStore = fn (array $users) => ['store' => ShoppingStore::factory()->create()->id];
$scatWrite = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => $ok, 'grandparent' => $ok, 'guestPreset' => 403, 'noGrants' => 403];

return [
    'api.shopping_list_catalog' => [
        'method' => 'GET',
        'uri' => '/api/v1/shopping/catalog',
        'auth' => 'bearer',
        'scopes' => ['shopping:read'],
        'expect' => ['guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200, 'grandparent' => 200, 'guestPreset' => 404, 'noGrants' => 403],
    ],
    'api.shopping_create_catalog_item' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/catalog',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'data' => fn () => ['name' => 'Matrix catalog item '.uniqid()],
        'expect' => $scatWrite(201),
    ],
    'api.shopping_update_catalog_item' => [
        'method' => 'PATCH',
        'uri' => '/api/v1/shopping/catalog/{item}',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => $scatItem,
        'data' => fn (array $users, array $params) => ['name' => 'Renamed catalog item '.$params['item']],
        'expect' => $scatWrite(200),
    ],
    'api.shopping_delete_catalog_item' => [
        'method' => 'DELETE',
        'uri' => '/api/v1/shopping/catalog/{item}',
        'auth' => 'bearer',
        'scopes' => ['shopping:write', 'delete'],
        'params' => $scatItem,
        'expect' => $scatWrite(204),
    ],
    'api.shopping_create_store' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/stores',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'data' => fn () => ['name' => 'Matrix store '.uniqid()],
        'expect' => $scatWrite(201),
    ],
    'api.shopping_update_store' => [
        'method' => 'PATCH',
        'uri' => '/api/v1/shopping/stores/{store}',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => $scatStore,
        'data' => fn (array $users, array $params) => ['name' => 'Renamed store '.$params['store']],
        'expect' => $scatWrite(200),
    ],
    'api.shopping_delete_store' => [
        'method' => 'DELETE',
        'uri' => '/api/v1/shopping/stores/{store}',
        'auth' => 'bearer',
        'scopes' => ['shopping:write', 'delete'],
        'params' => $scatStore,
        'expect' => $scatWrite(204),
    ],
];
