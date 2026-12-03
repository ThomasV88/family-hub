<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\RecipeStateService;

/** The caller's own preferred number of servings (null clears it). */
class SetServings implements CapabilityHandler
{
    public function __construct(private readonly RecipeStateService $state) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->state->servings($user, (int) $input['recipe'], isset($input['servings']) ? (int) $input['servings'] : null);

        return [];
    }
}
