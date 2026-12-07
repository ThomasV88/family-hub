<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Recipes\RecipePhotoResource;
use App\Models\Recipe;
use App\Models\RecipePhoto;
use App\Models\User;
use App\Recipes\Queries\RecipeQuery;
use App\Recipes\RecipeAccess;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Shared lookup of the recipe photo capabilities. The recipe is resolved through the visibility query first (a hidden
 * recipe is a 404 identical to an unknown id), then the authorship rule of the web for changes (403), then the photo
 * within that recipe (404). Writes share one budget per member, the numbers of the web throttle (30 per minute).
 */
abstract class PhotoHandler implements CapabilityHandler
{
    private const WRITES_PER_MINUTE = 30;

    public function __construct(protected readonly RecipeQuery $query, protected readonly RecipeAccess $access) {}

    abstract public function handle(User $user, array $input): array|ApiFile;

    protected function visible(User $user, array $input): Recipe
    {
        return $this->query->visible($user, (int) $input['recipe']);
    }

    /** Counts one write against the member's budget, then resolves the recipe for editing. */
    protected function editable(User $user, array $input): Recipe
    {
        $key = 'api-recipe-photos:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, self::WRITES_PER_MINUTE)) {
            throw new ApiDenied('too_many_requests', ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);

        $recipe = $this->visible($user, $input);
        if (! $this->access->mayEdit($user, $recipe)) {
            throw new ApiDenied('forbidden');
        }

        return $recipe;
    }

    protected function photo(Recipe $recipe, array $input): RecipePhoto
    {
        return $this->query->photo($recipe, (int) $input['photo']);
    }

    /** @return array{data: list<array<string, mixed>>} */
    protected function listOf(Recipe $recipe): array
    {
        return ['data' => $this->query->photos($recipe)->map(fn (RecipePhoto $p) => RecipePhotoResource::make($p))->values()->all()];
    }
}
