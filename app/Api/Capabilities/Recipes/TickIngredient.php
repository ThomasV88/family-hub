<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\RecipeStateService;

/** The caller's own tick on one ingredient of a visible recipe (an ingredient of another recipe is a 404). */
class TickIngredient implements CapabilityHandler
{
    public function __construct(private readonly RecipeStateService $state) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->state->tick($user, (int) $input['recipe'], (int) $input['ingredient_id'], (bool) $input['ticked']);

        return [];
    }
}
