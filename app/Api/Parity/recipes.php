<?php

/*
 * Recipes module (plan 17-13).
 * A web route is either covered by a capability (its `covers`) or excluded here with a reason of at least 15 characters.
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
];
