<?php

/*
 * Wishlist module (plans 17-14, 17-35).
 * A web route is either covered by a capability (its `covers`) or excluded here with a reason of at least 15 characters.
 * Pictures and link previews are capabilities since 17-35.
 */
return [
    'excluded' => [
        'wishlist.share' => 'PWA share-target entry page of the browser (receives a shared link and opens the wish form): not a data capability; wishlist_create_wish covers the write',
    ],
];
