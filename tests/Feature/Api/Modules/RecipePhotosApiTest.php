<?php

use App\Models\AuditEntry;
use App\Models\Recipe;
use App\Models\RecipePhoto;
use App\Recipes\Images\RecipeImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApiActor;
use Tests\Support\ImageFixtures;
use Tests\Support\RecipeFixtures;

function rphNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function rphPhoto(Recipe $recipe): RecipePhoto
{
    return app(RecipeImageStore::class)->add($recipe, ImageFixtures::jpeg(80, 60));
}

function rphFile(?string $bytes = null, string $name = 'pic.jpg'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes ?? ImageFixtures::jpeg(80, 60));
}

beforeEach(fn () => Storage::fake('local'));

test('reading: full and thumb bytes of a visible recipe, no-store attachment, hidden recipe and foreign photo are 404, bad size 422', function () {
    $me = RecipeFixtures::member();
    $other = RecipeFixtures::member();
    $shared = RecipeFixtures::sharedRecipe($other);
    $photo = rphPhoto($shared);
    $hidden = RecipeFixtures::privateRecipe($other);
    $hiddenPhoto = rphPhoto($hidden);
    $mine = RecipeFixtures::privateRecipe($me);
    $headers = ApiActor::headers($me, ['recipes:read']);

    $full = $this->get("/api/v1/recipes/{$shared->id}/photos/{$photo->id}?size=full", $headers)->assertOk();
    expect($full->headers->get('Cache-Control'))->toContain('no-store')
        ->and($full->headers->get('Content-Disposition'))->toContain("recipe-{$shared->id}-photo-{$photo->id}-full.jpg")
        ->and($full->streamedContent())->toBe(Storage::disk('local')->get($photo->path));

    rphNext();
    $thumb = $this->get("/api/v1/recipes/{$shared->id}/photos/{$photo->id}?size=thumb", $headers)->assertOk();
    expect($thumb->streamedContent())->toBe(Storage::disk('local')->get($photo->thumb_path));

    rphNext();
    $unknown = $this->getJson("/api/v1/recipes/999999/photos/{$photo->id}?size=full", $headers)->assertNotFound();
    rphNext();
    $private = $this->getJson("/api/v1/recipes/{$hidden->id}/photos/{$hiddenPhoto->id}?size=full", $headers)->assertNotFound();
    expect($private->json())->toBe($unknown->json());

    rphNext();
    $this->getJson("/api/v1/recipes/{$mine->id}/photos/{$photo->id}?size=full", $headers)->assertNotFound();
    rphNext();
    $this->getJson("/api/v1/recipes/{$shared->id}/photos/{$photo->id}?size=huge", $headers)->assertStatus(422);
    rphNext();
    $this->getJson("/api/v1/recipes/{$shared->id}/photos/{$photo->id}", $headers)->assertStatus(422);
    rphNext();
    $this->getJson("/api/v1/recipes/{$shared->id}/photos/{$photo->id}?size=full", ApiActor::headers($me, ['recipes:write']))->assertForbidden();
});

test('uploading: author stores a photo with the web pipeline, disguised file is 422, non-author 403, hidden 404, cap 422', function () {
    $me = RecipeFixtures::member();
    $other = RecipeFixtures::member();
    $mine = RecipeFixtures::privateRecipe($me);
    $headers = ApiActor::headers($me, ['recipes:write']);

    $created = $this->post("/api/v1/recipes/{$mine->id}/photos", ['image' => rphFile()], $headers)->assertCreated();
    expect(array_keys($created->json('data')))->toBe(['id', 'position', 'is_main'])
        ->and($created->json('data.is_main'))->toBeTrue()
        ->and(RecipePhoto::query()->where('recipe_id', $mine->id)->count())->toBe(1)
        ->and(Storage::disk('local')->exists(RecipePhoto::query()->findOrFail($created->json('data.id'))->path))->toBeTrue()
        ->and($created->getContent())->not->toContain('wish-images');
    expect(AuditEntry::query()->where('meta->capability', 'recipes_upload_photo')->where('meta->outcome', 'allowed')->exists())->toBeTrue();

    rphNext();
    $bad = $this->postJson("/api/v1/recipes/{$mine->id}/photos", ['image' => rphFile(ImageFixtures::html(), 'x.jpg')], $headers)->assertStatus(422);
    expect($bad->json('error.code'))->toBe('validation_failed')->and($bad->json('error.errors'))->toContain('image.recipes.image.err_type');

    rphNext();
    $this->postJson("/api/v1/recipes/{$mine->id}/photos", [], $headers)->assertStatus(422);

    $shared = RecipeFixtures::sharedRecipe($other);
    rphNext();
    $this->post("/api/v1/recipes/{$shared->id}/photos", ['image' => rphFile()], $headers)->assertForbidden();
    expect(RecipePhoto::query()->where('recipe_id', $shared->id)->count())->toBe(0);

    $hidden = RecipeFixtures::privateRecipe($other);
    rphNext();
    $this->post("/api/v1/recipes/{$hidden->id}/photos", ['image' => rphFile()], $headers)->assertNotFound();

    config(['recipes.photos.max_count' => 1]);
    rphNext();
    $this->postJson("/api/v1/recipes/{$mine->id}/photos", ['image' => rphFile()], $headers)->assertStatus(422);
    expect(RecipePhoto::query()->where('recipe_id', $mine->id)->count())->toBe(1);

    rphNext();
    $this->post("/api/v1/recipes/{$mine->id}/photos", ['image' => rphFile()], ApiActor::headers($me, ['recipes:read']))->assertForbidden();
});

test('main and move answer the photo list; only the author may change, a foreign photo id is 404', function () {
    $me = RecipeFixtures::member();
    $other = RecipeFixtures::member();
    $mine = RecipeFixtures::privateRecipe($me);
    $a = rphPhoto($mine);
    $b = rphPhoto($mine);
    $headers = ApiActor::headers($me, ['recipes:write']);

    $main = $this->postJson("/api/v1/recipes/{$mine->id}/photos/{$b->id}/main", [], $headers)->assertOk();
    expect(collect($main->json('data'))->pluck('id')->all())->toBe([$a->id, $b->id])
        ->and(collect($main->json('data'))->firstWhere('id', $b->id)['is_main'])->toBeTrue()
        ->and(collect($main->json('data'))->firstWhere('id', $a->id)['is_main'])->toBeFalse();

    rphNext();
    $moved = $this->postJson("/api/v1/recipes/{$mine->id}/photos/{$b->id}/move", ['direction' => 'earlier'], $headers)->assertOk();
    expect(collect($moved->json('data'))->pluck('id')->all())->toBe([$b->id, $a->id]);

    rphNext();
    $this->postJson("/api/v1/recipes/{$mine->id}/photos/{$b->id}/move", ['direction' => 'up'], $headers)->assertStatus(422);

    $foreign = rphPhoto(RecipeFixtures::sharedRecipe($other));
    rphNext();
    $this->postJson("/api/v1/recipes/{$mine->id}/photos/{$foreign->id}/main", [], $headers)->assertNotFound();

    $shared = RecipeFixtures::sharedRecipe($other);
    $sp = rphPhoto($shared);
    rphNext();
    $this->postJson("/api/v1/recipes/{$shared->id}/photos/{$sp->id}/main", [], $headers)->assertForbidden();
    rphNext();
    $this->postJson("/api/v1/recipes/{$shared->id}/photos/{$sp->id}/move", ['direction' => 'later'], $headers)->assertForbidden();
});

test('deleting needs the delete grant, removes the files and promotes the next photo', function () {
    $me = RecipeFixtures::member();
    $mine = RecipeFixtures::privateRecipe($me);
    $a = rphPhoto($mine);
    $b = rphPhoto($mine);
    $url = "/api/v1/recipes/{$mine->id}/photos/{$a->id}";

    $r = $this->deleteJson($url, [], ApiActor::headers($me, ['recipes:write']))->assertForbidden();
    expect($r->json('error.code'))->toBe('insufficient_scope')->and(RecipePhoto::query()->count())->toBe(2);

    rphNext();
    $this->deleteJson($url, [], ApiActor::headers($me, ['recipes:write', 'delete']))->assertNoContent();
    expect(RecipePhoto::query()->whereKey($a->id)->exists())->toBeFalse()
        ->and(Storage::disk('local')->exists($a->path))->toBeFalse()
        ->and($b->fresh()->is_main)->toBeTrue();
});

test('the 31st photo write within a minute is 429', function () {
    $me = RecipeFixtures::member();
    $mine = RecipeFixtures::privateRecipe($me);
    $photo = rphPhoto($mine);
    $headers = ApiActor::headers($me, ['recipes:write']);
    RateLimiter::clear('api-recipe-photos:'.$me->getKey());

    for ($i = 0; $i < 30; $i++) {
        rphNext();
        $this->postJson("/api/v1/recipes/{$mine->id}/photos/{$photo->id}/main", [], $headers)->assertOk();
    }
    rphNext();
    $r = $this->postJson("/api/v1/recipes/{$mine->id}/photos/{$photo->id}/main", [], $headers)->assertStatus(429);
    expect($r->json('error.code'))->toBe('too_many_requests');
});
