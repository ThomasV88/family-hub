<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Recipes\RecipeResource;
use App\Models\User;
use App\Recipes\Queries\RecipePayload;
use App\Recipes\RecipeService;

class CreateRecipe implements CapabilityHandler
{
    public function __construct(private readonly RecipeService $service, private readonly RecipePayload $payload) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $recipe = $this->service->create($user, $input, isset($input['import_id']) ? (string) $input['import_id'] : null);

        return ['data' => RecipeResource::make($this->payload->show($user, $recipe))];
    }
}
