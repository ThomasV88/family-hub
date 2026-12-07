<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\RecipeService;

class DeleteRecipe implements CapabilityHandler
{
    public function __construct(private readonly RecipeService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $this->service->delete($user, (int) $input['recipe']);

        return [];
    }
}
