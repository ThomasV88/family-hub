<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\RecipeStateService;

/** The caller's own done mark on one step of a visible recipe. */
class MarkStep implements CapabilityHandler
{
    public function __construct(private readonly RecipeStateService $state) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->state->stepDone($user, (int) $input['recipe'], (int) $input['step_id'], (bool) $input['done']);

        return [];
    }
}
