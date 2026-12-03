<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Recipes\RecipeResource;
use App\Models\User;
use App\Recipes\Queries\RecipePayload;
use App\Recipes\RecipeService;

/** Replaces the recipe with the sent content (lines with an id are kept, lines without one are new, missing ones are removed). Author only. */
class UpdateRecipe implements CapabilityHandler
{
    public function __construct(private readonly RecipeService $service, private readonly RecipePayload $payload) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $recipe = $this->service->update($user, (int) $input['recipe'], $input);

        return ['data' => RecipeResource::make($this->payload->show($user, $recipe))];
    }
}
