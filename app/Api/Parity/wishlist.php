<?php

/*
 * Wishlist module (plan 17-14).
 * A web route is either covered by a capability (its `covers`) or excluded here with a reason of at least 15 characters.
 */
return [
    'excluded' => [
        'wishlist.images.show' => 'Binary images and server-side URL fetching: SSRF surface for a token',
        'wishlist.images.store' => 'Binary images and server-side URL fetching: SSRF surface for a token',
        'wishlist.images.destroy' => 'Binary images and server-side URL fetching: SSRF surface for a token',
        'wishlist.images.fetch' => 'Binary images and server-side URL fetching: SSRF surface for a token',
        'wishlist.link-preview.start' => 'Server-side URL fetching: SSRF surface for a token',
        'wishlist.link-preview.show' => 'Server-side URL fetching: SSRF surface for a token',
        'wishlist.link-preview.image' => 'Server-side URL fetching: SSRF surface for a token',
        'wishlist.share' => 'PWA share-target page, a browser feature without data of its own',
    ],
];
