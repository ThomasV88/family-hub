<?php

use App\Access\AccessLevel;
use App\Models\ShoppingCatalogItem;
use App\Models\ShoppingStore;
use App\Models\ShoppingUnit;
use Tests\Support\ApiActor;
use Tests\Support\ShoppingFixtures;

function scatHeaders($user, array $scopes = ['shopping:read', 'shopping:write'])
{
    return ApiActor::headers($user, $scopes);
}

test('a member lists the catalog, stores and units with allowlisted keys only', function () {
    $user = ShoppingFixtures::user();
    $unit = ShoppingUnit::query()->orderBy('id')->firstOrFail();
    $item = ShoppingCatalogItem::factory()->create(['name' => 'Oat milk', 'default_unit_id' => $unit->id]);
    $item->forceFill(['image_path' => 'catalog/secret-file-name.webp'])->save();
    ShoppingStore::factory()->create(['name' => 'Corner shop']);

    $res = $this->getJson('/api/v1/shopping/catalog', scatHeaders($user, ['shopping:read']))->assertOk();
    $res->assertJsonPath('data.items.0.name', 'Oat milk')->assertJsonPath('data.items.0.has_image', true)
        ->assertJsonPath('data.stores.0.name', 'Corner shop')->assertJsonPath('data.stores.0.has_image', false);
    expect($res->json('data.items.0'))->toHaveKeys(['id', 'name', 'default_unit_id', 'has_image'])->and(array_keys($res->json('data.items.0')))->toHaveCount(4)
        ->and($res->json('data.units'))->not->toBeEmpty();
    $body = $res->getContent();
    expect($body)->not->toContain('secret-file-name')->not->toContain('"path"')->not->toContain('"disk"')->not->toContain('image_path');
});

test('catalog items are created, renamed and re-united through the service rules', function () {
    $user = ShoppingFixtures::user();
    $h = scatHeaders($user);
    $unit = ShoppingUnit::query()->orderBy('id')->firstOrFail();

    $created = $this->postJson('/api/v1/shopping/catalog', ['name' => 'Rice', 'default_unit_id' => $unit->id], $h)->assertCreated()
        ->assertJsonPath('name', 'Rice')->assertJsonPath('default_unit_id', $unit->id)->json();
    $this->patchJson("/api/v1/shopping/catalog/{$created['id']}", ['name' => 'Basmati rice', 'default_unit_id' => null], $h)->assertOk()
        ->assertJsonPath('name', 'Basmati rice')->assertJsonPath('default_unit_id', null);
    expect(ShoppingCatalogItem::find($created['id'])->created_by)->toBe($user->id);

    $this->postJson('/api/v1/shopping/catalog', ['name' => 'basmati RICE'], $h)->assertStatus(422);
    $this->postJson('/api/v1/shopping/catalog', ['name' => 'Pasta', 'default_unit_id' => 999999], $h)->assertStatus(422);
    $this->postJson('/api/v1/shopping/catalog', [], $h)->assertStatus(422);
    $this->patchJson('/api/v1/shopping/catalog/999999', ['name' => 'X'], $h)->assertNotFound();
});

test('stores are created and renamed', function () {
    $user = ShoppingFixtures::user();
    $h = scatHeaders($user);

    $store = $this->postJson('/api/v1/shopping/stores', ['name' => 'Tesco'], $h)->assertCreated()->assertJsonPath('has_image', false)->json();
    $this->patchJson("/api/v1/shopping/stores/{$store['id']}", ['name' => 'Lidl'], $h)->assertOk()->assertJsonPath('name', 'Lidl');
    $this->postJson('/api/v1/shopping/stores', ['name' => 'lidl'], $h)->assertStatus(422);
    $this->patchJson('/api/v1/shopping/stores/999999', ['name' => 'X'], $h)->assertNotFound();
});

test('deleting a catalog item or a store needs the delete grant', function () {
    $user = ShoppingFixtures::user();
    $item = ShoppingCatalogItem::factory()->create();
    $store = ShoppingStore::factory()->create();
    $write = scatHeaders($user);
    $delete = scatHeaders($user, ['shopping:write', 'delete']);

    $this->deleteJson("/api/v1/shopping/catalog/{$item->id}", [], $write)->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    $this->deleteJson("/api/v1/shopping/stores/{$store->id}", [], $write)->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    expect(ShoppingCatalogItem::find($item->id))->not->toBeNull()->and(ShoppingStore::find($store->id))->not->toBeNull();

    $this->app['auth']->forgetGuards();
    $this->deleteJson("/api/v1/shopping/catalog/{$item->id}", [], $delete)->assertNoContent();
    $this->deleteJson("/api/v1/shopping/stores/{$store->id}", [], $delete)->assertNoContent();
    expect(ShoppingCatalogItem::find($item->id))->toBeNull()->and(ShoppingStore::find($store->id))->toBeNull();
});

test('a view-only holder gets 404 on the list and 403 on every write; a holder without Shopping gets 403 everywhere', function () {
    $viewer = ShoppingFixtures::user(AccessLevel::View);
    $item = ShoppingCatalogItem::factory()->create();
    $h = scatHeaders($viewer, ['shopping:read', 'shopping:write', 'delete']);

    $this->getJson('/api/v1/shopping/catalog', $h)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    $this->postJson('/api/v1/shopping/catalog', ['name' => 'X'], $h)->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    $this->patchJson("/api/v1/shopping/catalog/{$item->id}", ['name' => 'X'], $h)->assertForbidden();
    $this->deleteJson("/api/v1/shopping/catalog/{$item->id}", [], $h)->assertForbidden();
    $this->postJson('/api/v1/shopping/stores', ['name' => 'X'], $h)->assertForbidden();

    $this->app['auth']->forgetGuards();
    $none = ShoppingFixtures::user(AccessLevel::None);
    $hn = scatHeaders($none, ['shopping:read', 'shopping:write', 'delete']);
    $this->getJson('/api/v1/shopping/catalog', $hn)->assertForbidden();
    $this->postJson('/api/v1/shopping/stores', ['name' => 'X'], $hn)->assertForbidden();
    expect(ShoppingCatalogItem::find($item->id))->not->toBeNull();
});
