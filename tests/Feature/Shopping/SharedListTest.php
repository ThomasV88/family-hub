<?php

use App\Audit\AuditEvent;
use App\Models\AuditEntry;
use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Models\ShoppingUnit;
use App\Models\User;
use App\Shopping\ItemState;
use App\Shopping\ListStatus;
use App\Shopping\Mail\ShoppingListText;
use App\Shopping\MemberRole;
use App\Shopping\Share\ShareLinkService;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\ShoppingFixtures as F;

/** @return array{owner: User, list: ShoppingList, link: ShoppingShareLink, token: string, items: list<ShoppingItem>} */
function sharedScene(ListStatus $status = ListStatus::Open, int $items = 2, string $name = 'Babka'): array
{
    $owner = F::user();
    $owner->forceFill(['name' => 'Owner Olga'])->save();
    $list = F::list($owner, null, $status);
    $made = [];
    for ($i = 1; $i <= $items; $i++) {
        $made[] = F::item($list, ['name' => "Item $i", 'created_by' => $owner->id]);
    }
    $token = ShareLinkService::newToken();
    $link = ShoppingShareLink::factory()->withToken($token)->create(['list_id' => $list->id, 'name' => $name]);

    return ['owner' => $owner, 'list' => $list, 'link' => $link, 'token' => $token, 'items' => $made];
}

beforeEach(function () {
    RateLimiter::clear('shopping-share-miss:127.0.0.1');
});

it('shows the list to an anonymous visitor with exactly the allowlisted props', function () {
    $s = sharedScene();
    $unit = ShoppingUnit::query()->first();
    $s['items'][0]->forceFill(['unit_id' => $unit?->id, 'note' => 'ripe', 'quantity' => 2])->save();

    $response = $this->get('/s/'.$s['token'])->assertOk();
    $page = $response->viewData('page');

    expect($page['component'])->toBe('Shopping/Shared');
    $shared = ['locale', 'availableLocales', 'messages', 'app', 'errors'];
    $own = array_values(array_diff(array_keys($page['props']), $shared));
    sort($own);
    expect($own)->toBe(['abilities', 'items', 'list', 'token', 'units']);

    $props = $page['props'];
    expect($props['list']['name'])->toBe($s['list']->name)
        ->and($props['list']['ownerName'])->toBe('Owner Olga')
        ->and($props['list']['forName'])->toBe('Babka')
        ->and($props['list']['status'])->toBe('open')
        ->and($props['items'])->toHaveCount(2)
        ->and(array_keys($props['items'][0]))->toBe(['id', 'name', 'quantity', 'unitId', 'note', 'state'])
        ->and($props['abilities'])->toBe(['start' => true, 'mark' => false, 'finish' => false])
        ->and($props['token'])->toBe($s['token']);
    foreach (['auth', 'help', 'avatars', 'flash'] as $key) {
        expect($props)->not->toHaveKey($key);
    }
    expect($s['link']->fresh()->last_used_at)->not->toBeNull();
});

it('does not reveal e-mails, ids of people or other members anywhere in the page object', function () {
    $s = sharedScene();
    $other = F::user();
    F::member($s['list'], $other, MemberRole::Contributor);
    $other->forceFill(['name' => 'Zzz Member Name'])->save();

    $page = $this->get('/s/'.$s['token'])->assertOk()->viewData('page');
    // The translation table is shared, not list data, and legitimately contains words such as "responsible".
    unset($page['props']['messages']);
    $json = json_encode($page);

    expect($json)->not->toContain($s['owner']->email)->and($json)->not->toContain($other->email)
        ->and($json)->not->toContain('Zzz Member Name')
        ->and($json)->not->toContain('"email"')->and($json)->not->toContain('members')->and($json)->not->toContain('responsible');
});

it('gives a signed-in visitor no auth data on the public page', function () {
    $s = sharedScene();
    $me = F::user();
    $me->forceFill(['name' => 'Signed In Sam'])->save();

    $json = json_encode($this->actingAs($me)->get('/s/'.$s['token'])->assertOk()->viewData('page'));

    expect($json)->not->toContain('Signed In Sam')->and($json)->not->toContain($me->email);
});

it('answers 404 for unknown, revoked and malformed tokens', function () {
    $s = sharedScene();
    $this->get('/s/'.ShareLinkService::newToken())->assertNotFound();
    $this->get('/s/short')->assertNotFound();
    $s['link']->forceFill(['revoked_at' => now()])->save();
    $this->get('/s/'.$s['token'])->assertNotFound();
});

it('starts shopping through the link', function () {
    $s = sharedScene();

    $this->put("/s/{$s['token']}/lock")->assertStatus(303)->assertRedirect('/s/'.$s['token']);

    $list = $s['list']->fresh();
    expect($list->status)->toBe(ListStatus::Locked)->and($list->locked_by)->toBeNull()->and($list->shopper_link_id)->toBe($s['link']->id)
        ->and($list->locked_at)->not->toBeNull();
});

it('refuses to start an empty or finished list', function () {
    $empty = sharedScene(ListStatus::Open, 0);
    $this->put("/s/{$empty['token']}/lock")->assertStatus(409);

    $done = sharedScene(ListStatus::Done);
    $this->put("/s/{$done['token']}/lock")->assertStatus(409);
});

it('marks items bought, unavailable and back to pending while locked', function () {
    $s = sharedScene(ListStatus::Locked);
    $item = $s['items'][0];

    foreach (['bought', 'unavailable', 'pending'] as $state) {
        $this->put("/s/{$s['token']}/items/{$item->id}/state", ['state' => $state])->assertStatus(303);
        expect($item->fresh()->state->value)->toBe($state)->and($item->fresh()->state_changed_by)->toBeNull();
    }
    expect($s['list']->fresh()->shopper_link_id)->toBe($s['link']->id);
});

it('refuses marks on an open list, a foreign item and an invalid state', function () {
    $open = sharedScene();
    $this->put("/s/{$open['token']}/items/{$open['items'][0]->id}/state", ['state' => 'bought'])->assertStatus(409);

    $s = sharedScene(ListStatus::Locked);
    $foreign = F::item(F::list($s['owner']));
    $this->put("/s/{$s['token']}/items/{$foreign->id}/state", ['state' => 'bought'])->assertNotFound();
    $this->put("/s/{$s['token']}/items/{$s['items'][0]->id}/state", ['state' => 'nope'])->assertStatus(422);
    $this->put("/s/{$s['token']}/items/{$s['items'][0]->id}/state", [])->assertStatus(422);
    expect($s['items'][0]->fresh()->state)->toBe(ItemState::Pending);
});

it('finishes once nothing is pending, without a carry list and with one audit row', function () {
    $s = sharedScene(ListStatus::Locked);
    $this->post("/s/{$s['token']}/finish")->assertStatus(409);

    $s['items'][0]->forceFill(['state' => ItemState::Bought])->save();
    $s['items'][1]->forceFill(['state' => ItemState::Unavailable])->save();
    $this->post("/s/{$s['token']}/finish")->assertStatus(303);
    $this->post("/s/{$s['token']}/finish")->assertStatus(303);

    $list = $s['list']->fresh();
    expect($list->status)->toBe(ListStatus::Done)->and($list->done_by)->toBeNull()->and($list->done_at)->not->toBeNull()
        ->and($list->shopper_link_id)->toBe($s['link']->id);
    expect(ShoppingList::query()->count())->toBe(1);
    $audit = AuditEntry::query()->where('event', AuditEvent::ShoppingShareFinished->value)->sole();
    expect($audit->meta)->toEqual(['list' => $list->id, 'link' => $s['link']->id])->and($audit->actor_id)->toBeNull();
});

it('shows a link-shopped list to the owner, in the mail text and to the staging audit', function () {
    $s = sharedScene(ListStatus::Locked, 2, 'Babka');
    $this->put("/s/{$s['token']}/items/{$s['items'][0]->id}/state", ['state' => 'bought'])->assertStatus(303);
    $this->put("/s/{$s['token']}/items/{$s['items'][1]->id}/state", ['state' => 'unavailable'])->assertStatus(303);
    $this->post("/s/{$s['token']}/finish")->assertStatus(303);

    $this->actingAs($s['owner'])->get("/shopping/lists/{$s['list']->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('list.status', 'done')->where('list.shopper', ['name' => 'Babka']));

    $text = ShoppingListText::for($s['list']->fresh(), 'en');
    expect($text['body'])->toContain('Item 1');

    // Staging audit: the link-shopped rows have null user columns, which must not fail it.
    $s['owner']->forceFill(['email' => 'owner@example.test'])->save();
    $original = app()->environment();
    app()['env'] = 'staging';
    try {
        $this->artisan('staging:audit')->assertExitCode(0);
    } finally {
        app()['env'] = $original;
    }
});

it('answers 404 on every route once the link is revoked', function () {
    $s = sharedScene(ListStatus::Locked);
    $s['link']->forceFill(['revoked_at' => now()])->save();
    $item = $s['items'][0]->id;

    $this->get('/s/'.$s['token'])->assertNotFound();
    $this->put("/s/{$s['token']}/lock")->assertNotFound();
    $this->put("/s/{$s['token']}/items/{$item}/state", ['state' => 'bought'])->assertNotFound();
    $this->post("/s/{$s['token']}/finish")->assertNotFound();
});

it('lets a done list be viewed read-only', function () {
    $s = sharedScene(ListStatus::Done);

    $page = $this->get('/s/'.$s['token'])->assertOk()->viewData('page');
    expect($page['props']['abilities'])->toBe(['start' => false, 'mark' => false, 'finish' => false]);
});

it('keeps other app pages behind sign-in', function () {
    $s = sharedScene();

    $this->get('/shopping')->assertRedirect('/login');
    $this->get("/shopping/lists/{$s['list']->id}")->assertRedirect('/login');
});
