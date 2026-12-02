<?php

use App\Access\AccessLevel;
use App\Audit\AuditEvent;
use App\Models\AuditEntry;
use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Shopping\ListStatus;
use App\Shopping\Share\ShareLinkService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Tests\Support\ShoppingFixtures as F;

beforeEach(function () {
    $this->withoutMiddleware(PreventRequestForgery::class);
});

function shareUrl(ShoppingList $list): string
{
    return "/shopping/lists/{$list->id}/share-links";
}

it('creates a link, flashes the URL once and stores only the hash', function () {
    $me = F::user();
    $list = F::list($me);

    $response = $this->actingAs($me)->post(shareUrl($list), ['name' => '  Babka   Anna ']);

    $response->assertStatus(303)->assertSessionHas('toast.key', 'shopping.toast.share_created');
    $link = ShoppingShareLink::query()->sole();
    $flash = session('flash_data.shareLink');
    expect($link->name)->toBe('Babka Anna')->and($link->created_by)->toBe($me->id)->and($link->list_id)->toBe($list->id);
    expect($flash['url'])->toMatch('#/s/[A-Za-z0-9_-]{43}$#')->and($flash['name'])->toBe('Babka Anna');
    $token = substr($flash['url'], strrpos($flash['url'], '/') + 1);
    expect($link->token_hash)->toHaveLength(64)->and(hash('sha256', $token))->toBe($link->token_hash);

    foreach (DB::select('select * from shopping_share_links') as $row) {
        foreach ((array) $row as $value) {
            expect((string) $value)->not->toContain($token);
        }
    }
});

it('refuses an empty or overlong name', function () {
    $me = F::user();
    $list = F::list($me);

    $this->actingAs($me)->post(shareUrl($list), ['name' => '   '])->assertSessionHasErrors(['name' => 'shopping.error.share_name_invalid']);
    $this->actingAs($me)->post(shareUrl($list), [])->assertSessionHasErrors(['name' => 'shopping.error.share_name_invalid']);
    $this->actingAs($me)->post(shareUrl($list), ['name' => str_repeat('a', 201)])->assertSessionHasErrors(['name' => 'shopping.error.share_name_invalid']);
    expect(ShoppingShareLink::query()->count())->toBe(0);
});

it('trims the name to 60 characters', function () {
    $me = F::user();
    $list = F::list($me);

    $this->actingAs($me)->post(shareUrl($list), ['name' => str_repeat('a', 150)])->assertStatus(303);
    expect(mb_strlen(ShoppingShareLink::query()->sole()->name))->toBe(60);
});

it('limits the active links per list and does not count revoked ones', function () {
    config(['shopping.share.max_active' => 2]);
    $me = F::user();
    $list = F::list($me);
    ShoppingShareLink::factory()->count(2)->create(['list_id' => $list->id]);

    $this->actingAs($me)->post(shareUrl($list), ['name' => 'Third'])->assertSessionHasErrors(['name' => 'shopping.error.share_limit']);

    ShoppingShareLink::query()->first()->forceFill(['revoked_at' => now()])->save();
    $this->actingAs($me)->post(shareUrl($list), ['name' => 'Third'])->assertStatus(303)->assertSessionHasNoErrors();
    expect(ShoppingShareLink::query()->count())->toBe(3);
});

it('allows only managers to create links', function () {
    $owner = F::user();
    $contributor = F::user();
    $outsider = F::user();
    $list = F::list($owner, null, ListStatus::Open, [$contributor]);

    $this->actingAs($contributor)->post(shareUrl($list), ['name' => 'X'])->assertForbidden();
    $this->actingAs($outsider)->post(shareUrl($list), ['name' => 'X'])->assertNotFound();
    expect(ShoppingShareLink::query()->count())->toBe(0);
});

it('lets the effective responsible person with Shopping edit create a link', function () {
    $owner = F::user();
    $resp = F::user();
    $list = F::list($owner, $resp);

    $this->actingAs($resp)->post(shareUrl($list), ['name' => 'X'])->assertStatus(303);
    expect(ShoppingShareLink::query()->count())->toBe(1);
});

it('answers 409 for a done list', function () {
    $me = F::user();
    $list = F::list($me, null, ListStatus::Done);

    $this->actingAs($me)->post(shareUrl($list), ['name' => 'X'])->assertStatus(409);
});

it('revokes once, audits once and keeps the first revoked_at', function () {
    $me = F::user();
    $list = F::list($me);
    $link = ShoppingShareLink::factory()->create(['list_id' => $list->id]);

    $this->actingAs($me)->delete(shareUrl($list).'/'.$link->id)->assertStatus(303)->assertSessionHas('toast.key', 'shopping.toast.share_revoked');
    $first = $link->fresh()->revoked_at;
    expect($first)->not->toBeNull();

    $this->travel(5)->minutes();
    $this->actingAs($me)->delete(shareUrl($list).'/'.$link->id)->assertStatus(303);
    expect($link->fresh()->revoked_at->equalTo($first))->toBeTrue();
    expect(AuditEntry::query()->where('event', AuditEvent::ShoppingShareRevoked->value)->count())->toBe(1);
});

it('answers 404 when revoking a link of another list', function () {
    $me = F::user();
    $list = F::list($me);
    $other = F::list($me);
    $link = ShoppingShareLink::factory()->create(['list_id' => $other->id]);

    $this->actingAs($me)->delete(shareUrl($list).'/'.$link->id)->assertNotFound();
    expect($link->fresh()->revoked_at)->toBeNull();
});

it('audits create and revoke with ids only', function () {
    $me = F::user();
    $list = F::list($me);

    $this->actingAs($me)->post(shareUrl($list), ['name' => 'Secret Name']);
    $link = ShoppingShareLink::query()->sole();
    $this->actingAs($me)->delete(shareUrl($list).'/'.$link->id);

    $created = AuditEntry::query()->where('event', 'shopping_share_created')->sole();
    $revoked = AuditEntry::query()->where('event', 'shopping_share_revoked')->sole();
    expect($created->meta)->toEqual(['list' => $list->id, 'link' => $link->id])
        ->and($revoked->meta)->toEqual(['list' => $list->id, 'link' => $link->id]);
    expect(json_encode(AuditEntry::query()->get()->toArray()))->not->toContain('Secret Name');
});

it('shows the share ability and the links to the manager only', function () {
    $owner = F::user();
    $contributor = F::user();
    $list = F::list($owner, null, ListStatus::Open, [$contributor]);
    $old = ShoppingShareLink::factory()->create(['list_id' => $list->id, 'name' => 'Old', 'created_at' => now()->subDay()]);
    $old->forceFill(['revoked_at' => now()])->save();
    ShoppingShareLink::factory()->create(['list_id' => $list->id, 'name' => 'Newer', 'created_at' => now()->subHour()]);
    ShoppingShareLink::factory()->create(['list_id' => $list->id, 'name' => 'Newest']);

    $this->actingAs($owner)->get("/shopping/lists/{$list->id}")->assertInertia(fn ($p) => $p
        ->where('abilities.share', true)
        ->has('shareLinks', 3)
        ->where('shareLinks.0.name', 'Newest')
        ->where('shareLinks.1.name', 'Newer')
        ->where('shareLinks.2.name', 'Old')
        ->where('shareLinks.2.revoked', true)
        ->has('shareLinks.0', fn ($l) => $l->hasAll(['id', 'name', 'createdAt', 'lastUsedAt', 'revoked']))
        ->where('list.shopper', null));

    $this->actingAs($contributor)->get("/shopping/lists/{$list->id}")->assertInertia(fn ($p) => $p
        ->where('abilities.share', false)->missing('shareLinks'));
});

it('hides the share ability on a done list', function () {
    $owner = F::user();
    $list = F::list($owner, null, ListStatus::Done);

    $this->actingAs($owner)->get("/shopping/lists/{$list->id}")->assertInertia(fn ($p) => $p->where('abilities.share', false)->has('shareLinks'));
});

it('exposes the shopper name and clears it when the list is unlocked', function () {
    $owner = F::user();
    $list = F::list($owner, null, ListStatus::Locked);
    $link = ShoppingShareLink::factory()->create(['list_id' => $list->id, 'name' => 'Babka']);
    $list->forceFill(['shopper_link_id' => $link->id])->save();

    $this->actingAs($owner)->get("/shopping/lists/{$list->id}")->assertInertia(fn ($p) => $p->where('list.shopper', ['name' => 'Babka']));

    $this->actingAs($owner)->put("/shopping/lists/{$list->id}/lock", ['locked' => false])->assertStatus(303);
    expect($list->fresh()->shopper_link_id)->toBeNull();
});

it('generates unique 43 character tokens', function () {
    $a = ShareLinkService::newToken();
    expect($a)->toMatch('/^[A-Za-z0-9_-]{43}$/')->and(ShareLinkService::newToken())->not->toBe($a);
});

it('denies creation without Shopping edit', function () {
    $viewer = F::user(AccessLevel::View);
    $list = F::list($viewer);

    $this->actingAs($viewer)->post(shareUrl($list), ['name' => 'X'])->assertForbidden();
});
