<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Models\User;
use App\Recipes\Images\RecipeImageStore;
use App\Recipes\Queries\RecipeQuery;
use App\Recipes\RecipeAccess;

/** Makes one photo the main photo of a recipe the holder authored; answers the recipe's photo list. */
class SetMainPhoto extends PhotoHandler
{
    public function __construct(RecipeQuery $query, RecipeAccess $access, private readonly RecipeImageStore $store)
    {
        parent::__construct($query, $access);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        $recipe = $this->editable($user, $input);
        $this->store->makeMain($recipe, $this->photo($recipe, $input));

        return $this->listOf($recipe);
    }
}
