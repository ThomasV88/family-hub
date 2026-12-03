<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Pagination;
use App\Api\Resources\Recipes\RecipeSummaryResource;
use App\Models\User;
use App\Recipes\Queries\RecipePayload;
use App\Recipes\Queries\RecipeQuery;

/** The recipes the overview shows (same filters, same visibility), newest first, paged by cursor over at most RecipeQuery::MAX_PAGE web pages. */
class ListRecipes implements CapabilityHandler
{
    public function __construct(private readonly RecipePayload $payload) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $filters = [
            'q' => trim((string) ($input['q'] ?? '')),
            'ingredient' => trim((string) ($input['ingredient'] ?? '')),
            'categories' => array_values(array_map('strval', (array) ($input['categories'] ?? []))),
            'author' => isset($input['author']) ? (int) $input['author'] : null,
            'show' => (string) ($input['show'] ?? 'all'),
            'favourites' => (bool) ($input['favourites'] ?? false),
        ];
        $rows = array_map(
            fn (array $r) => RecipeSummaryResource::make($r),
            $this->payload->index($user, $filters, RecipeQuery::MAX_PAGE)['recipes'],
        );

        return Pagination::slice($rows, $input['cursor'] ?? null, isset($input['limit']) ? (int) $input['limit'] : null);
    }
}
