<?php

use App\Models\ShoppingCatalogItem;
use App\Models\ShoppingList;
use App\Models\ShoppingStore;

// REST API rows for catalog pictures, store logos and the list e-mail (plan 17-23), real Bearer tokens per role. Statuses are literal.
// The rows do not touch the disk: the matrix items have no picture (reads answer 404 to everyone who passes the gate, an upload
// without a file is 422, a delete is 204); real files, sniffing and the mail budget are proved in ShoppingMediaApiTest.
// Shopping view holders (guest preset) may look; writes need edit (403 for the preset); admin and noGrants hold no Shopping grant (403).
// The e-mail goes to the array transport (phpunit.xml). Only the parent has a place on the list: other editors answer 404.

$smItem = fn (array $users) => ['item' => ShoppingCatalogItem::factory()->create()->id];
$smStore = fn (array $users) => ['store' => ShoppingStore::factory()->create()->id];
$smList = fn (array $users) => ['list' => ShoppingList::factory()->create(['creator_id' => $users['parent']->id, 'responsible_id' => $users['parent']->id])->id];

$smRead = ['guest' => 401, 'admin' => 403, 'parent' => 404, 'child' => 404, 'grandparent' => 404, 'guestPreset' => 404, 'noGrants' => 403];
$smWrite = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => $ok, 'grandparent' => $ok, 'guestPreset' => 403, 'noGrants' => 403];

return [
    'api.shopping_get_catalog_image' => ['method' => 'GET', 'uri' => '/api/v1/shopping/catalog/{item}/image?variant=full', 'auth' => 'bearer', 'scopes' => ['shopping:read'], 'params' => $smItem, 'expect' => $smRead],
    'api.shopping_upload_catalog_image' => ['method' => 'POST', 'uri' => '/api/v1/shopping/catalog/{item}/image', 'auth' => 'bearer', 'scopes' => ['shopping:write'], 'params' => $smItem, 'expect' => $smWrite(422)],
    'api.shopping_delete_catalog_image' => ['method' => 'DELETE', 'uri' => '/api/v1/shopping/catalog/{item}/image', 'auth' => 'bearer', 'scopes' => ['shopping:write', 'delete'], 'params' => $smItem, 'expect' => $smWrite(204)],
    'api.shopping_get_store_image' => ['method' => 'GET', 'uri' => '/api/v1/shopping/stores/{store}/image?variant=thumb', 'auth' => 'bearer', 'scopes' => ['shopping:read'], 'params' => $smStore, 'expect' => $smRead],
    'api.shopping_upload_store_image' => ['method' => 'POST', 'uri' => '/api/v1/shopping/stores/{store}/image', 'auth' => 'bearer', 'scopes' => ['shopping:write'], 'params' => $smStore, 'expect' => $smWrite(422)],
    'api.shopping_delete_store_image' => ['method' => 'DELETE', 'uri' => '/api/v1/shopping/stores/{store}/image', 'auth' => 'bearer', 'scopes' => ['shopping:write', 'delete'], 'params' => $smStore, 'expect' => $smWrite(204)],
    'api.shopping_mail_list' => [
        'method' => 'POST',
        'uri' => '/api/v1/shopping/lists/{list}/mail',
        'auth' => 'bearer',
        'scopes' => ['shopping:write'],
        'params' => $smList,
        'data' => fn () => ['addresses' => ['matrix-'.uniqid().'@example.test']],
        'expect' => ['guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 404, 'grandparent' => 404, 'guestPreset' => 403, 'noGrants' => 403],
    ],
];
