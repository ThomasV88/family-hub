<?php

use App\Models\Wish;
use Illuminate\Support\Facades\Queue;

// REST API rows for wish pictures and link previews (plan 17-35), real Bearer tokens per role. Statuses are literal.
// The wish belongs to the parent: the child and the grandparent are givers on that list, so they see it but may not edit it (403);
// the recipient-side parent edits. The wishes carry no picture and no link, so nothing touches the disk or the network:
// a picture read is 404 for everyone who passes the gate, an upload without a file is 422, a fetch without a link is a no-op 202.
// Link previews dispatch a job: the queue is faked inside the params closure (the test environment runs queues synchronously).
// Admin and guest preset and noGrants hold no wishlist grant (403).

$wmWish = fn (array $users) => ['wish' => Wish::factory()->create(['owner_id' => $users['parent']->id])->id];
$wmQueue = function (array $users) {
    Queue::fake();

    return [];
};
$wmNone = ['guest' => 401, 'admin' => 403, 'guestPreset' => 403, 'noGrants' => 403];
$wmEditors = fn (int $parent, int $child, int $grandparent) => $wmNone + ['parent' => $parent, 'child' => $child, 'grandparent' => $grandparent];
$wmToken = str_repeat('a', 40);

return [
    'api.wishlist_get_wish_image' => ['method' => 'GET', 'uri' => '/api/v1/wishlist/wishes/{wish}/image?variant=full', 'auth' => 'bearer', 'scopes' => ['wishlist:read'], 'params' => $wmWish, 'expect' => $wmEditors(404, 404, 404)],
    'api.wishlist_upload_wish_image' => ['method' => 'POST', 'uri' => '/api/v1/wishlist/wishes/{wish}/image', 'auth' => 'bearer', 'scopes' => ['wishlist:write'], 'params' => $wmWish, 'expect' => $wmEditors(422, 403, 403)],
    'api.wishlist_delete_wish_image' => ['method' => 'DELETE', 'uri' => '/api/v1/wishlist/wishes/{wish}/image', 'auth' => 'bearer', 'scopes' => ['wishlist:write', 'delete'], 'params' => $wmWish, 'expect' => $wmEditors(204, 403, 403)],
    'api.wishlist_fetch_wish_image' => ['method' => 'POST', 'uri' => '/api/v1/wishlist/wishes/{wish}/image/fetch', 'auth' => 'bearer', 'scopes' => ['wishlist:write'], 'params' => $wmWish, 'expect' => $wmEditors(202, 403, 403)],
    'api.wishlist_start_link_preview' => ['method' => 'POST', 'uri' => '/api/v1/wishlist/link-preview', 'auth' => 'bearer', 'scopes' => ['wishlist:write'], 'params' => $wmQueue, 'data' => ['url' => 'https://shop.example/item'], 'expect' => $wmEditors(202, 202, 202)],
    'api.wishlist_get_link_preview' => ['method' => 'GET', 'uri' => '/api/v1/wishlist/link-preview?token='.$wmToken, 'auth' => 'bearer', 'scopes' => ['wishlist:write'], 'expect' => $wmEditors(404, 404, 404)],
    'api.wishlist_get_link_preview_image' => ['method' => 'GET', 'uri' => '/api/v1/wishlist/link-preview/image?token='.$wmToken, 'auth' => 'bearer', 'scopes' => ['wishlist:read'], 'expect' => $wmEditors(404, 404, 404)],
];
