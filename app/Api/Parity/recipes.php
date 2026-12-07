<?php

/*
 * Recipes module (plans 17-13, 17-24, 17-29).
 * A web route is either covered by a capability (its `covers`) or excluded here with a reason of at least 15 characters.
 */
return [
    'excluded' => [
        'recipes.create' => 'Empty create-form page of the web UI: no data of its own, recipes_create_recipe covers the write',
    ],
];
