<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\RecipeService;
use App\Recipes\RecipeVisibility;

class SetRecipeVisibility implements CapabilityHandler
{
    public function __construct(private readonly RecipeService $service) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $recipe = $this->service->setVisibility($user, (int) $input['recipe'], RecipeVisibility::from((string) $input['visibility']));

        return ['data' => ['id' => $recipe->id, 'visibility' => $recipe->visibility->value]];
    }
}
