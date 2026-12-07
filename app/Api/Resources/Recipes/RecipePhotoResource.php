<?php

namespace App\Api\Resources\Recipes;

use App\Api\ApiResource;
use App\Models\RecipePhoto;

/** A photo of a recipe: ids and order only. The bytes come from recipes_get_photo, never a path or a URL. */
final class RecipePhotoResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['id' => 'integer', 'position' => 'integer', 'is_main' => 'boolean'];
    }

    /** @return array<string, mixed> */
    public static function make(RecipePhoto $photo): array
    {
        return ['id' => $photo->id, 'position' => $photo->position, 'is_main' => $photo->is_main];
    }
}
