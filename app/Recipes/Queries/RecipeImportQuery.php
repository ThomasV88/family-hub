<?php

namespace App\Recipes\Queries;

use App\Models\RecipeImport;
use App\Models\User;
use Illuminate\Support\Str;

/** The member's own import rows; another member's id and a malformed id both give null. */
final class RecipeImportQuery
{
    public function findOwn(User $user, string $id): ?RecipeImport
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        return RecipeImport::query()->whereKey($id)->where('user_id', $user->id)->first();
    }
}
