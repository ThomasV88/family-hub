<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Models\User;
use App\Recipes\Images\RecipeImageStore;
use App\Recipes\Queries\RecipeQuery;
use App\Recipes\RecipeAccess;

/** Moves one photo one place earlier or later (at the edge nothing changes); answers the recipe's photo list. */
class MoveRecipePhoto extends PhotoHandler
{
    public function __construct(RecipeQuery $query, RecipeAccess $access, private readonly RecipeImageStore $store)
    {
        parent::__construct($query, $access);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        $recipe = $this->editable($user, $input);
        $this->store->move($recipe, $this->photo($recipe, $input), (string) $input['direction']);

        return $this->listOf($recipe);
    }
}
