<?php

/*
 * Recipes module (plan 17-13).
 * Module plans edit only their own file: move a route from 'pending' to a capability's covers, or to
 * 'excluded' with a reason of at least 15 characters (and list it in their SUMMARY). 'pending' disappears in 17-19.
 */
return [
    'excluded' => [
        'recipes.photos.show' => 'Binary photo management is not offered through the API',
        'recipes.photos.store' => 'Binary photo management is not offered through the API',
        'recipes.photos.main' => 'Binary photo management is not offered through the API',
        'recipes.photos.move' => 'Binary photo management is not offered through the API',
        'recipes.photos.destroy' => 'Binary photo management is not offered through the API',
        'recipes.create' => 'Empty form page with no data of its own',
        'recipes.imports.notice' => 'Acknowledging the AI data notice is a personal decision taken in the app; the API import refuses until it was given, like the web',
    ],
    'pending' => [],
];
