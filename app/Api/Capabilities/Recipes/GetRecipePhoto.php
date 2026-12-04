<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** The full or the thumbnail JPEG of one photo of a recipe the holder may see, as a non-cacheable attachment. */
class GetRecipePhoto extends PhotoHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $recipe = $this->visible($user, $input);
        $photo = $this->photo($recipe, $input);
        $thumb = $input['size'] === 'thumb';
        $path = $thumb ? $photo->thumb_path : $photo->path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return new ApiFile('local', $path, 'image/jpeg', "recipe-{$recipe->id}-photo-{$photo->id}-{$input['size']}.jpg");
    }
}
