<?php

namespace App\Api\Resources\Recipes;

use App\Api\ApiResource;

final class RecipeSummaryResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'integer',
            'title' => 'string',
            'main_photo_id' => 'integer|null',
            'prep_minutes' => 'integer|null',
            'cook_minutes' => 'integer|null',
            'servings' => 'integer|null',
            'visibility' => 'string',
            'categories' => 'array',
            'author' => 'object',
            'favourite' => 'boolean',
        ];
    }

    /**
     * @param  array<string, mixed>  $r  one row of RecipePayload::index()['recipes']
     * @return array<string, mixed>
     */
    public static function make(array $r): array
    {
        return [
            'id' => $r['id'],
            'title' => $r['title'],
            'main_photo_id' => $r['mainPhoto']['id'] ?? null,
            'prep_minutes' => $r['prepMinutes'],
            'cook_minutes' => $r['cookMinutes'],
            'servings' => $r['servings'],
            'visibility' => $r['visibility'],
            'categories' => $r['categories'],
            'author' => ['id' => $r['author']['id'], 'name' => $r['author']['name'], 'is_me' => $r['author']['isMe']],
            'favourite' => $r['favourite'],
        ];
    }
}
