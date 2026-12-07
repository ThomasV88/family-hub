<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Recipes\RecipeResource;
use App\Models\User;
use App\Recipes\Queries\RecipePayload;
use App\Recipes\Queries\RecipeQuery;

/** One visible recipe with the caller's own marks. A private recipe of someone else is a 404, like an unknown id. */
class GetRecipe implements CapabilityHandler
{
    public function __construct(private readonly RecipeQuery $query, private readonly RecipePayload $payload) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return ['data' => RecipeResource::make($this->payload->show($user, $this->query->find($user, (int) $input['recipe'])))];
    }
}
