<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\Resources\Recipes\RecipePhotoResource;
use App\Http\Requests\Recipes\UploadRecipePhotoRequest;
use App\Models\User;
use App\Recipes\Images\RecipeImageStore;
use App\Recipes\Queries\RecipeQuery;
use App\Recipes\RecipeAccess;
use App\Wishlist\Catalog\ImageRejected;
use App\Wishlist\Catalog\WishImageWriteFailed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * One photo through the web's pipeline: the same rules and size limit (UploadRecipePhotoRequest), the same content
 * sniffing, re-encoding and EXIF stripping (RecipeImageStore), the same per-recipe cap. The recipe is resolved and its
 * authorship checked before the body is validated.
 */
class UploadRecipePhoto extends PhotoHandler
{
    public function __construct(RecipeQuery $query, RecipeAccess $access, private readonly RecipeImageStore $store)
    {
        parent::__construct($query, $access);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        $recipe = $this->editable($user, $input);

        $request = new UploadRecipePhotoRequest;
        $validator = Validator::make($input, $request->rules(), $request->messages());
        if ($validator->fails()) {
            throw new ApiDenied('validation_failed', [], $this->keys($validator->errors()->messages()));
        }
        $file = $input['image'] ?? null;
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw new ApiDenied('validation_failed', [], ['image.recipes.image.err_type']);
        }

        try {
            $photo = $this->store->add($recipe, $file);
        } catch (ImageRejected $e) {
            $key = match ($e->reason) {
                'too_large' => 'recipes.image.err_size',
                'too_many_pixels' => 'recipes.image.err_pixels',
                'busy' => 'recipes.image.err_write',
                default => 'recipes.image.err_type',
            };
            throw new ApiDenied('validation_failed', [], ['image.'.$key]);
        } catch (WishImageWriteFailed) {
            throw new ApiDenied('server_error');
        } catch (ValidationException $e) {
            throw new ApiDenied('validation_failed', [], $this->keys($e->errors()));
        }

        return ['data' => RecipePhotoResource::make($photo)];
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @return list<string>
     */
    private function keys(array $errors): array
    {
        $keys = [];
        foreach ($errors as $field => $messages) {
            foreach ($messages as $message) {
                $keys[] = $field.'.'.$message;
            }
        }

        return $keys;
    }
}
