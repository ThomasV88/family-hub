<?php

/*
 * Shopping module (plan 17-12).
 * Module plans edit only their own file: move a route from 'pending' to a capability's covers, or to
 * 'excluded' with a reason of at least 15 characters (and list it in their SUMMARY). 'pending' disappears in 17-19.
 */
return [
    'excluded' => [
        'shopping.catalog.image.show' => 'Catalog images belong to Settings > Shopping administration, not the token API',
        'shopping.catalog.image.store' => 'Catalog images belong to Settings > Shopping administration, not the token API',
        'shopping.catalog.image.destroy' => 'Catalog images belong to Settings > Shopping administration, not the token API',
        'shopping.stores.image.show' => 'Store images belong to Settings > Shopping administration, not the token API',
        'shopping.stores.image.store' => 'Store images belong to Settings > Shopping administration, not the token API',
        'shopping.stores.image.destroy' => 'Store images belong to Settings > Shopping administration, not the token API',
        'shopping.lists.mail' => 'Sends e-mail from the family server to arbitrary addresses: an abuse channel for a stolen token',
    ],
    'pending' => [],
];
