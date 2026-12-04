<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\Resources\Recipes\RecipeImportResource;
use App\Api\Resources\Recipes\RecipeResource;
use App\Api\Resources\Recipes\RecipeSummaryResource;
use App\Models\AuditEntry;
use App\Models\Recipe;
use App\Models\RecipeImport;
use App\Models\ShoppingList;
use App\Recipes\Import\FetchRecipePage;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ApiActor;
use Tests\Support\RecipeFixtures;
use Tests\Support\RecipeImportFixtures as F;
use Tests\Support\RecipeShoppingFixtures;

function rapiNext(): void
{
    // Different tokens in one test: drop the cached guard and the scoped ApiContext.
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function rapiForm(array $over = []): array
{
    return array_replace([
        'title' => 'Tomato soup', 'visibility' => 'private',
        'ingredients' => [['name' => 'Tomato', 'quantity' => '3']], 'steps' => [['body' => 'Boil.']],
    ], $over);
}

test('list shows what the recipe book shows and hides private recipes of others', function () {
    $me = RecipeFixtures::member();
    $other = RecipeFixtures::member();
    $mine = RecipeFixtures::privateRecipe($me, ['title' => 'My secret cake']);
    $shared = RecipeFixtures::sharedRecipe($other, ['title' => 'Shared pie']);
    $hidden = RecipeFixtures::privateRecipe($other, ['title' => 'Hidden stew']);

    $response = $this->getJson('/api/v1/recipes', ApiActor::headers($me, ['recipes:read']))->assertOk();
    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toContain($mine->id, $shared->id)->not->toContain($hidden->id)
        ->and(array_keys($response->json('data.0')))->toEqualCanonicalizing(array_keys(RecipeSummaryResource::schema()));

    rapiNext();
    $found = $this->getJson('/api/v1/recipes?show=shared', ApiActor::headers($me, ['recipes:read']))->assertOk();
    expect(collect($found->json('data'))->pluck('id')->all())->toBe([$shared->id]);

    rapiNext();
    $this->getJson('/api/v1/recipes?show=bogus', ApiActor::headers($me, ['recipes:read']))->assertStatus(422);
});

test('get: a private recipe of another member is 404 like an unknown id, an own private one is 200, keys are the allowlist', function () {
    $me = RecipeFixtures::member();
    $other = RecipeFixtures::member();
    $hidden = RecipeFixtures::privateRecipe($other);
    $mine = RecipeFixtures::privateRecipe($me);
    $headers = ApiActor::headers($me, ['recipes:read']);

    $unknown = $this->getJson('/api/v1/recipes/999999', $headers);
    $foreign = $this->getJson("/api/v1/recipes/{$hidden->id}", $headers);
    expect($foreign->status())->toBe(404)->and($foreign->json())->toBe($unknown->json());

    $own = $this->getJson("/api/v1/recipes/{$mine->id}", $headers)->assertOk();
    expect(array_keys($own->json('data')))->toEqualCanonicalizing(array_keys(RecipeResource::schema()))
        ->and($own->json('data.photos'))->toBe([])
        ->and($own->json('data.abilities.edit'))->toBeTrue();
});

test('create, update, visibility and delete follow the author rules; delete needs the delete grant', function () {
    $me = RecipeFixtures::member();
    $other = RecipeFixtures::member();

    $created = $this->postJson('/api/v1/recipes', rapiForm(), ApiActor::headers($me, ['recipes:write']))->assertCreated();
    $id = $created->json('data.id');
    expect($created->json('data.title'))->toBe('Tomato soup')->and($created->json('data.visibility'))->toBe('private');

    rapiNext();
    $this->postJson('/api/v1/recipes', rapiForm(['title' => '']), ApiActor::headers($me, ['recipes:write']))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    rapiNext();
    $this->postJson('/api/v1/recipes', rapiForm(['source_url' => 'javascript:alert(1)']), ApiActor::headers($me, ['recipes:write']))->assertStatus(422);
    rapiNext();
    $this->postJson('/api/v1/recipes', rapiForm(['ingredients' => [['name' => 'Salt', 'quantity' => '0']]]), ApiActor::headers($me, ['recipes:write']))->assertStatus(422);

    rapiNext();
    $this->patchJson("/api/v1/recipes/$id", rapiForm(['title' => 'Better soup']), ApiActor::headers($me, ['recipes:write']))
        ->assertOk()->assertJsonPath('data.title', 'Better soup');

    rapiNext();
    $this->putJson("/api/v1/recipes/$id/visibility", ['visibility' => 'shared'], ApiActor::headers($me, ['recipes:write']))
        ->assertOk()->assertJsonPath('data.visibility', 'shared');

    // Another member sees it now but may not change it (403), and cannot tell a private one apart from an unknown id (404).
    rapiNext();
    $this->patchJson("/api/v1/recipes/$id", rapiForm(), ApiActor::headers($other, ['recipes:write']))->assertForbidden();

    rapiNext();
    $this->json('DELETE', "/api/v1/recipes/$id", [], ApiActor::headers($me, ['recipes:write']))
        ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    expect(Recipe::whereKey($id)->exists())->toBeTrue();

    rapiNext();
    $this->json('DELETE', "/api/v1/recipes/$id", [], ApiActor::headers($me, ['recipes:write', 'delete']))->assertNoContent();
    expect(Recipe::whereKey($id)->exists())->toBeFalse();
});

test('own marks change only the holder state and show in the recipe', function () {
    $me = RecipeFixtures::member();
    $other = RecipeFixtures::member();
    $recipe = RecipeFixtures::sharedRecipe($other);
    $ingredient = $recipe->ingredients()->value('id');
    $step = $recipe->steps()->value('id');

    $this->postJson("/api/v1/recipes/{$recipe->id}/ingredients/tick", ['ingredient_id' => $ingredient, 'ticked' => true], ApiActor::headers($me, ['recipes:write']))->assertNoContent();
    rapiNext();
    $this->postJson("/api/v1/recipes/{$recipe->id}/steps/done", ['step_id' => $step, 'done' => true], ApiActor::headers($me, ['recipes:write']))->assertNoContent();
    rapiNext();
    $this->putJson("/api/v1/recipes/{$recipe->id}/favourite", ['favourite' => true], ApiActor::headers($me, ['recipes:write']))->assertNoContent();
    rapiNext();
    $this->putJson("/api/v1/recipes/{$recipe->id}/note", ['note' => 'Less salt'], ApiActor::headers($me, ['recipes:write']))->assertNoContent();
    rapiNext();
    $this->putJson("/api/v1/recipes/{$recipe->id}/servings", ['servings' => 6], ApiActor::headers($me, ['recipes:write']))->assertNoContent();
    rapiNext();

    $state = $this->getJson("/api/v1/recipes/{$recipe->id}", ApiActor::headers($me, ['recipes:read']))->json('data.state');
    expect($state)->toBe(['favourite' => true, 'note' => 'Less salt', 'servings' => 6, 'ticked_ingredient_ids' => [$ingredient], 'done_step_ids' => [$step]]);

    rapiNext();
    $theirs = $this->getJson("/api/v1/recipes/{$recipe->id}", ApiActor::headers($other, ['recipes:read']))->json('data.state');
    expect($theirs['favourite'])->toBeFalse()->and($theirs['ticked_ingredient_ids'])->toBe([]);

    rapiNext();
    $this->postJson("/api/v1/recipes/{$recipe->id}/progress/reset", [], ApiActor::headers($me, ['recipes:write']))->assertNoContent();
    rapiNext();
    $after = $this->getJson("/api/v1/recipes/{$recipe->id}", ApiActor::headers($me, ['recipes:read']))->json('data.state');
    expect($after['ticked_ingredient_ids'])->toBe([])->and($after['done_step_ids'])->toBe([])->and($after['favourite'])->toBeTrue();

    // An ingredient of another recipe and a bad value are refused.
    rapiNext();
    $foreignLine = RecipeFixtures::sharedRecipe($other)->ingredients()->value('id');
    $this->postJson("/api/v1/recipes/{$recipe->id}/ingredients/tick", ['ingredient_id' => $foreignLine, 'ticked' => true], ApiActor::headers($me, ['recipes:write']))->assertNotFound();
    rapiNext();
    $this->putJson("/api/v1/recipes/{$recipe->id}/servings", ['servings' => 0], ApiActor::headers($me, ['recipes:write']))->assertStatus(422);
});

test('adding to shopping needs both scopes and the live Shopping edit level', function () {
    $me = RecipeShoppingFixtures::member('edit');
    $recipe = RecipeFixtures::sharedRecipe($me);
    $body = ['target' => 'new', 'name' => 'From recipe', 'items' => [['name' => 'Tomato', 'quantity' => '2']]];

    // recipes:read alone: the token lacks a Shopping scope (the documented divergence from the web session).
    $this->postJson("/api/v1/recipes/{$recipe->id}/shopping", $body, ApiActor::headers($me, ['recipes:read']))
        ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    rapiNext();
    $this->getJson("/api/v1/recipes/{$recipe->id}/shopping", ApiActor::headers($me, ['recipes:read']))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    expect(ShoppingList::count())->toBe(0);

    rapiNext();
    $preview = $this->getJson("/api/v1/recipes/{$recipe->id}/shopping", ApiActor::headers($me, ['recipes:read', 'shopping:read']))->assertOk();
    expect($preview->json('data.rows'))->toHaveCount(3)->and(array_keys($preview->json('data.rows.0')))->toContain('ingredient_id', 'match', 'suggested_unit_id');

    rapiNext();
    $this->postJson("/api/v1/recipes/{$recipe->id}/shopping", $body, ApiActor::headers($me, ['recipes:read', 'shopping:write']))
        ->assertOk()->assertJsonPath('data.count', 1)->assertJsonPath('data.list_name', 'From recipe');
    expect(ShoppingList::count())->toBe(1);

    // Both scopes, but the live Shopping level is only view: refused by the runner, nothing added, preview too.
    $viewer = RecipeShoppingFixtures::member('view');
    $shared = RecipeFixtures::sharedRecipe($me);
    rapiNext();
    $this->postJson("/api/v1/recipes/{$shared->id}/shopping", $body, ApiActor::headers($viewer, ['recipes:read', 'shopping:write']))
        ->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    rapiNext();
    $this->getJson("/api/v1/recipes/{$shared->id}/shopping", ApiActor::headers($viewer, ['recipes:read', 'shopping:read']))
        ->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    expect(ShoppingList::count())->toBe(1);
});

test('starting an import is refused until recipes_acknowledge_import_notice was called', function () {
    Queue::fake();
    F::enableCodex();
    $user = F::member(null);

    $this->postJson('/api/v1/recipes/imports', ['url' => F::PAGE_URL], ApiActor::headers($user, ['recipes:write']))
        ->assertStatus(409)->assertJsonPath('error.code', 'conflict')->assertJsonPath('error.errors.0', 'ai_notice_required')
        ->assertJsonPath('error.details.providers', ['codex']);
    expect(RecipeImport::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('an acknowledged member starts an import (202), reads its status, and may cancel and discard it', function () {
    Queue::fake();
    F::enableCodex();
    $user = F::member();

    $started = $this->postJson('/api/v1/recipes/imports', ['url' => F::PAGE_URL], ApiActor::headers($user, ['recipes:write']))->assertStatus(202);
    $id = $started->json('data.id');
    expect($started->json('data.outcome'))->toBe('started');
    Queue::assertPushed(FetchRecipePage::class);

    rapiNext();
    $status = $this->getJson("/api/v1/recipes/imports/$id", ApiActor::headers($user, ['recipes:write']))->assertOk();
    expect(array_keys($status->json('data')))->toEqualCanonicalizing(array_keys(RecipeImportResource::schema()))
        ->and($status->json('data.host'))->toBe(F::PAGE_HOST)->and($status->json('data.draft'))->toBeNull();

    rapiNext();
    $this->postJson("/api/v1/recipes/imports/$id/cancel", [], ApiActor::headers($user, ['recipes:write']))->assertNoContent();
    rapiNext();
    $this->json('DELETE', "/api/v1/recipes/imports/$id", [], ApiActor::headers($user, ['recipes:write']))
        ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    rapiNext();
    $this->json('DELETE', "/api/v1/recipes/imports/$id", [], ApiActor::headers($user, ['recipes:write', 'delete']))->assertNoContent();

    rapiNext();
    $this->postJson('/api/v1/recipes/imports', ['url' => 'javascript:alert(1)'], ApiActor::headers($user, ['recipes:write']))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
});

test('another member import is 404 on get, cancel and delete, identical to an unknown id', function () {
    Queue::fake();
    $owner = F::member();
    $other = F::member();
    $import = RecipeImport::factory()->failed()->create(['user_id' => $owner->id]);
    $unknown = '00000000-0000-4000-8000-000000000000';

    foreach ([['GET', ''], ['POST', '/cancel'], ['DELETE', '']] as [$verb, $suffix]) {
        rapiNext();
        $foreign = $this->json($verb, "/api/v1/recipes/imports/{$import->id}$suffix", [], ApiActor::headers($other, ['recipes:write', 'delete']));
        rapiNext();
        $missing = $this->json($verb, "/api/v1/recipes/imports/$unknown$suffix", [], ApiActor::headers($other, ['recipes:write', 'delete']));
        expect($foreign->status())->toBe(404)->and($foreign->json())->toBe($missing->json());
    }
});

test('a ready import hands over its draft, which creating the recipe consumes', function () {
    Queue::fake();
    $user = F::member();
    $import = RecipeImport::factory()->ready()->create(['user_id' => $user->id]);

    $got = $this->getJson("/api/v1/recipes/imports/{$import->id}", ApiActor::headers($user, ['recipes:write']))->assertOk();
    expect($got->json('data.status'))->toBe('ready')->and($got->json('data.draft.import_id'))->toBe($import->id)
        ->and($got->json('data.draft'))->not->toHaveKey('aiFields');

    rapiNext();
    $this->postJson('/api/v1/recipes', rapiForm(['import_id' => $import->id]), ApiActor::headers($user, ['recipes:write']))->assertCreated()
        ->assertJsonPath('data.created_via', 'url');
});

test('the AI limit is per token: the 11th start in an hour is 429, another token of the same member is limited separately', function () {
    Queue::fake();
    F::enableCodex();
    $user = F::member();
    $a = ApiActor::headers($user, ['recipes:write']);
    $b = ApiActor::headers($user, ['recipes:write']);

    // Every call counts against the limiter, so refused addresses (422) use it up like real starts.
    for ($i = 1; $i <= 10; $i++) {
        rapiNext();
        $this->postJson('/api/v1/recipes/imports', ['url' => 'javascript:x'], $a)->assertStatus(422);
    }
    rapiNext();
    $limited = $this->postJson('/api/v1/recipes/imports', ['url' => 'javascript:x'], $a);
    expect($limited->status())->toBe(429)->and($limited->json('error.code'))->toBe('too_many_requests');

    rapiNext();
    $this->postJson('/api/v1/recipes/imports', ['url' => 'javascript:x'], $b)->assertStatus(422);
});

test('a guest-preset token (Recipes view only) cannot write, and every call leaves an audit row', function () {
    $viewer = RecipeFixtures::member('view');
    $recipe = RecipeFixtures::sharedRecipe(RecipeFixtures::member());

    $this->putJson("/api/v1/recipes/{$recipe->id}/favourite", ['favourite' => true], ApiActor::headers($viewer, ['recipes:write']))
        ->assertForbidden()->assertJsonPath('error.code', 'forbidden');

    $row = AuditEntry::where('event', 'api_call')->latest('id')->first();
    expect($row->meta)->toMatchArray(['capability' => 'recipes_set_favourite', 'outcome' => 'denied_level']);
    // Module access of the viewer is unchanged by the refused call.
    expect($viewer->modulePermissions()->where('module', Module::Recipes->value)->value('level'))->toBe(AccessLevel::View);
});
