<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Models\User;
use App\Recipes\Images\RecipeImageStore;
use App\Recipes\Queries\RecipeQuery;
use App\Recipes\RecipeAccess;

/** Removes one photo of a recipe the holder authored (the next photo is promoted when it was the main one). */
class DeleteRecipePhoto extends PhotoHandler
{
    public function __construct(RecipeQuery $query, RecipeAccess $access, private readonly RecipeImageStore $store)
    {
        parent::__construct($query, $access);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        $recipe = $this->editable($user, $input);
        $this->store->remove($recipe, $this->photo($recipe, $input));

        return [];
    }
}
