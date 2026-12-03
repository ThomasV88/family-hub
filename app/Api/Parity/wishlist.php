<?php

/*
 * Wishlist module (plan 17-14).
 * Module plans edit only their own file: move a route from 'pending' to a capability's covers, or to
 * 'excluded' with a reason of at least 15 characters (and list it in their SUMMARY). 'pending' disappears in 17-19.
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
    'pending' => [],
];
