<?php

use App\Models\RecipeImport;
use App\Models\User;
use App\Recipes\Queries\RecipeImportQuery;
use Illuminate\Support\Str;

it('finds only the member\'s own import', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $id = (string) Str::uuid();
    RecipeImport::factory()->ready(['title' => 'x'])->create(['id' => $id, 'user_id' => $owner->id]);
    $query = app(RecipeImportQuery::class);

    expect($query->findOwn($owner, $id)?->id)->toBe($id)
        ->and($query->findOwn($other, $id))->toBeNull()
        ->and($query->findOwn($owner, 'not-a-uuid'))->toBeNull()
        ->and($query->findOwn($owner, (string) Str::uuid()))->toBeNull();
});
