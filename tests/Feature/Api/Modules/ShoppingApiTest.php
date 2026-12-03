<?php

use App\Access\AccessLevel;
use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Models\User;
use App\Shopping\ListStatus;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Tests\Support\ApiActor;
use Tests\Support\ShoppingFixtures;

function sapiHeaders(User $user, array $scopes = ['shopping:read', 'shopping:write']): array
{
    return ApiActor::headers($user, $scopes);
}

test('a member runs the whole shopping flow: create, add, edit, lock, tick, finish, copy', function () {
    $user = ShoppingFixtures::user();
    $h = sapiHeaders($user);

    $list = $this->postJson('/api/v1/shopping/lists', ['name' => 'Weekend'], $h)->assertCreated()->json();
    expect($list['status'])->toBe('open')->and($list['responsible']['id'])->toBe($user->id);

    $this->postJson("/api/v1/shopping/lists/{$list['id']}/items", ['items' => [['name' => 'Milk', 'quantity' => '1,5'], ['name' => 'Bread']]], $h)
        ->assertOk()->assertJsonPath('added', 2);
    $items = $this->getJson("/api/v1/shopping/lists/{$list['id']}", $h)->assertOk()->json('items');
    expect($items)->toHaveCount(2)->and($items[0]['quantity'])->toBe('1.50');

    $this->patchJson("/api/v1/shopping/lists/{$list['id']}/items/{$items[1]['id']}", ['note' => 'Rye'], $h)->assertOk()->assertJsonPath('note', 'Rye');
    $this->postJson("/api/v1/shopping/lists/{$list['id']}/lock", ['locked' => true], $h)->assertOk()->assertJsonPath('status', 'locked');
    foreach ($items as $i) {
        $this->postJson("/api/v1/shopping/lists/{$list['id']}/items/{$i['id']}/state", ['state' => 'bought'], $h)->assertOk()->assertJsonPath('state', 'bought');
    }
    $this->postJson("/api/v1/shopping/lists/{$list['id']}/finish", [], $h)->assertOk()->assertJsonPath('list.status', 'done')->assertJsonPath('carry', null);
    $copy = $this->postJson("/api/v1/shopping/lists/{$list['id']}/copy", ['name' => 'Next week', 'keep' => false], $h)->assertCreated()->json();
    expect($copy['status'])->toBe('open')->and($copy['items'])->toHaveCount(2);

    $this->getJson('/api/v1/shopping/lists?tab=archive', $h)->assertOk()->assertJsonPath('data.0.id', $list['id']);
    $this->getJson('/api/v1/shopping/lists', $h)->assertOk()->assertJsonPath('data.0.id', $copy['id']);
});

test('deleting a list or an item needs the delete grant', function () {
    $user = ShoppingFixtures::user();
    $list = ShoppingFixtures::list($user);
    $item = ShoppingFixtures::item($list);
    $write = sapiHeaders($user);
    $delete = sapiHeaders($user, ['shopping:write', 'delete']);

    $this->deleteJson("/api/v1/shopping/lists/{$list->id}/items/{$item->id}", [], $write)->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    $this->deleteJson("/api/v1/shopping/lists/{$list->id}", [], $write)->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');

    // The test app keeps the first resolved bearer token; a second token needs a fresh guard (as the endpoint matrix does).
    $this->app['auth']->forgetGuards();
    $this->deleteJson("/api/v1/shopping/lists/{$list->id}/items/{$item->id}", [], $delete)->assertNoContent();
    $this->deleteJson("/api/v1/shopping/lists/{$list->id}", [], $delete)->assertNoContent();
    expect(ShoppingList::find($list->id))->toBeNull();
});

test('a list the user is not a member of answers 404 like an unknown id, for reads and writes', function () {
    $owner = ShoppingFixtures::user();
    $other = ShoppingFixtures::user();
    $list = ShoppingFixtures::list($owner);
    $h = sapiHeaders($other, ['shopping:read', 'shopping:write', 'delete']);

    $this->getJson("/api/v1/shopping/lists/{$list->id}", $h)->assertNotFound();
    $this->getJson('/api/v1/shopping/lists/999999', $h)->assertNotFound();
    $this->patchJson("/api/v1/shopping/lists/{$list->id}", ['name' => 'X'], $h)->assertNotFound();
    $this->deleteJson("/api/v1/shopping/lists/{$list->id}", [], $h)->assertNotFound();
    expect(collect($this->getJson('/api/v1/shopping/lists', $h)->json('data'))->pluck('id')->all())->not->toContain($list->id);
});

test('a view-only member can read but every write is refused', function () {
    $owner = ShoppingFixtures::user();
    $viewer = ShoppingFixtures::user(AccessLevel::View);
    $list = ShoppingFixtures::list($owner);
    $h = sapiHeaders($viewer);

    $this->postJson('/api/v1/shopping/lists', ['name' => 'X'], $h)->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    $this->getJson('/api/v1/shopping/lists', $h)->assertOk();
    expect($list->status)->toBe(ListStatus::Open);
});

test('input rules mirror the web form', function () {
    $user = ShoppingFixtures::user();
    $h = sapiHeaders($user);
    $list = ShoppingFixtures::list($user);

    $this->postJson('/api/v1/shopping/lists', ['name' => ''], $h)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $this->postJson("/api/v1/shopping/lists/{$list->id}/items", ['items' => [['name' => 'X', 'quantity' => '0']]], $h)->assertStatus(422);
    $this->postJson("/api/v1/shopping/lists/{$list->id}/items", ['items' => [['name' => 'X', 'quantity' => 'abc']]], $h)->assertStatus(422);
    $this->postJson("/api/v1/shopping/lists/{$list->id}/lock", ['locked' => true], $h)->assertStatus(422);
    $this->patchJson("/api/v1/shopping/lists/{$list->id}", ['remind_at' => '2001-01-01T10:00'], $h)->assertStatus(422);
    $this->getJson('/api/v1/shopping/lists?tab=nope', $h)->assertStatus(422);
});

test('no response holds a share-link token, url or field', function () {
    $user = ShoppingFixtures::user();
    $list = ShoppingFixtures::list($user);
    ShoppingFixtures::item($list);
    $h = sapiHeaders($user);

    $this->withoutMiddleware(PreventRequestForgery::class);
    $this->actingAs($user)->post("/shopping/lists/{$list->id}/share-links", ['name' => 'Dad']);
    expect(ShoppingShareLink::query()->where('list_id', $list->id)->count())->toBe(1);
    $this->app['auth']->forgetGuards();

    $bodies = [
        $this->getJson("/api/v1/shopping/lists/{$list->id}", $h)->assertOk()->getContent(),
        $this->getJson('/api/v1/shopping/lists', $h)->assertOk()->getContent(),
        $this->postJson("/api/v1/shopping/lists/{$list->id}/lock", ['locked' => true], $h)->assertOk()->getContent(),
    ];
    foreach ($bodies as $body) {
        expect($body)->not->toContain('/s/')->not->toContain('share')->not->toContain('token')->not->toContain('shopper');
    }
});
