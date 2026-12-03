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
    'pending' => [
        'wishlist.giving.reserve',
        'wishlist.giving.cancel',
        'wishlist.giving.cobuy.open',
        'wishlist.giving.cobuy.close',
        'wishlist.giving.contribution.update',
        'wishlist.giving.contribution.destroy',
        'wishlist.giving.shopping',
        'wishlist.groups.store',
        'wishlist.groups.update',
        'wishlist.groups.members.update',
        'wishlist.groups.destroy',
        'wishlist.groups.leave',
        'wishlist.occasions.index',
        'wishlist.occasions.store',
        'wishlist.occasions.update',
        'wishlist.occasions.destroy',
        'wishlist.members.dates.update',
        'wishlist.namedays.search',
        'wishlist.index',
        'wishlist.wishes.store',
        'wishlist.wishes.update',
        'wishlist.wishes.destroy',
        'wishlist.wishes.received.store',
        'wishlist.wishes.received.destroy',
    ],
];
