<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\RecipeStateService;

/** Clears the caller's ticks and done marks of this recipe; favourite, note and servings stay. */
class ResetProgress implements CapabilityHandler
{
    public function __construct(private readonly RecipeStateService $state) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->state->reset($user, (int) $input['recipe']);

        return [];
    }
}
