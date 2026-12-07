<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\RecipeStateService;

/** The caller's own private note on a recipe (null clears it). */
class SetNote implements CapabilityHandler
{
    public function __construct(private readonly RecipeStateService $state) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->state->note($user, (int) $input['recipe'], isset($input['note']) ? (string) $input['note'] : null);

        return [];
    }
}
