<?php

use App\Recipes\Images\RecipeImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ImageFixtures;
use Tests\Support\RecipeFixtures;

// REST API rows for the recipe photos (real Bearer tokens per role, see EndpointMatrixTest). Literal statuses.
// The parent authors a shared recipe with two photos on a fake disk: child and grandparent (Recipes edit, not the author)
// may read photos and are refused changes; the guest preset (Recipes view only) reads but may not write.
$photos = function (array $users): array {
    Storage::fake('local');
    $recipe = RecipeFixtures::sharedRecipe($users['parent']);
    $store = app(RecipeImageStore::class);
    $first = $store->add($recipe, ImageFixtures::jpeg(80, 60));
    $second = $store->add($recipe, ImageFixtures::jpeg(80, 60));

    return ['recipe' => $recipe->id, 'photo' => $first->id, 'second' => $second->id];
};
$authorOnly = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];
$read = ['guest' => 401, 'admin' => 403, 'parent' => 200, 'child' => 200, 'grandparent' => 200, 'guestPreset' => 200, 'noGrants' => 403];
$base = '/api/v1/recipes/{recipe}/photos';

return [
    'api.recipes_get_photo' => ['method' => 'GET', 'uri' => $base.'/{photo}?size=full', 'auth' => 'bearer', 'scopes' => ['recipes:read'], 'params' => $photos, 'expect' => $read],
    'api.recipes_upload_photo' => [
        'method' => 'POST', 'uri' => $base, 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $photos,
        'data' => fn () => ['image' => UploadedFile::fake()->createWithContent('matrix.jpg', ImageFixtures::jpeg(80, 60))],
        'expect' => $authorOnly(201),
    ],
    'api.recipes_set_main_photo' => ['method' => 'POST', 'uri' => $base.'/{photo}/main', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $photos, 'expect' => $authorOnly(200)],
    'api.recipes_move_photo' => ['method' => 'POST', 'uri' => $base.'/{photo}/move', 'auth' => 'bearer', 'scopes' => ['recipes:write'], 'params' => $photos, 'data' => ['direction' => 'later'], 'expect' => $authorOnly(200)],
    'api.recipes_delete_photo' => ['method' => 'DELETE', 'uri' => $base.'/{photo}', 'auth' => 'bearer', 'scopes' => ['recipes:write', 'delete'], 'params' => $photos, 'expect' => $authorOnly(204)],
];
