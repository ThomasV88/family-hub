<?php

use App\Access\Preset;
use App\Models\User;
use App\Models\Wish;
use App\Models\WishContribution;
use App\Models\WishlistGroup;
use App\Models\WishlistManager;
use App\Models\WishOccasion;
use App\Models\WishReservation;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ApiActor;

/** Bearer headers for $user; a fresh guard and scoped state so several tokens can be used in one test. */
function wapi(User $user, array $scopes = ['wishlist:read', 'wishlist:write']): array
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();

    return ApiActor::headers($user, $scopes);
}

function wapiUser(string $name = 'Person', Preset $preset = Preset::Parent): User
{
    return User::factory()->withPreset($preset)->create(['name' => $name]);
}

test('an owner creates, updates, receives, un-receives and deletes a wish', function () {
    Queue::fake();
    $owner = wapiUser();

    $wish = $this->postJson('/api/v1/wishlist/wishes', [
        'title' => '  Lego set ', 'price' => '49,90', 'currency' => 'EUR', 'priority' => 'top',
        'urls' => [['url' => 'https://shop.example/lego', 'label' => 'Shop']],
    ], wapi($owner))->assertCreated()->json();

    expect($wish['title'])->toBe('Lego set')->and($wish['price'])->toBe('49.90')->and($wish['priority'])->toBe('top')
        ->and($wish['urls'])->toHaveCount(1)->and($wish['urls'][0]['host'])->toBe('shop.example')->and($wish['received'])->toBeFalse();

    $this->patchJson("/api/v1/wishlist/wishes/{$wish['id']}", ['notes' => 'Blue box'], wapi($owner))
        ->assertOk()->assertJsonPath('notes', 'Blue box')->assertJsonPath('title', 'Lego set');

    $this->postJson("/api/v1/wishlist/wishes/{$wish['id']}/received", [], wapi($owner))->assertOk()->assertJsonPath('received', true);
    $me = $this->getJson('/api/v1/wishlist/me', wapi($owner))->assertOk()->json();
    expect($me['wishes'])->toBe([])->and($me['received'])->toHaveCount(1)->and($me['owner']['id'])->toBe($owner->id);

    $this->deleteJson("/api/v1/wishlist/wishes/{$wish['id']}/received", [], wapi($owner))->assertOk()->assertJsonPath('received', false);
    $this->getJson('/api/v1/wishlist/me', wapi($owner))->assertOk()->assertJsonCount(1, 'wishes');

    $this->deleteJson("/api/v1/wishlist/wishes/{$wish['id']}", [], wapi($owner, ['wishlist:write']))
        ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    $this->deleteJson("/api/v1/wishlist/wishes/{$wish['id']}", [], wapi($owner, ['wishlist:write', 'delete']))->assertNoContent();
    expect(Wish::find($wish['id']))->toBeNull();
});

test('wish input rules mirror the web form', function () {
    $owner = wapiUser();
    $h = wapi($owner);

    $this->postJson('/api/v1/wishlist/wishes', ['title' => ''], $h)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
    $this->postJson('/api/v1/wishlist/wishes', ['title' => 'X', 'price' => '12.345'], $h)->assertStatus(422);
    $this->postJson('/api/v1/wishlist/wishes', ['title' => 'X', 'currency' => 'JPY'], $h)->assertStatus(422);
    $this->postJson('/api/v1/wishlist/wishes', ['title' => 'X', 'priority' => 'must'], $h)->assertStatus(422);
    $this->postJson('/api/v1/wishlist/wishes', ['title' => 'X', 'urls' => [['url' => 'javascript:alert(1)']]], $h)->assertStatus(422);
    $this->postJson('/api/v1/wishlist/wishes', ['title' => 'X', 'owner_id' => $owner->id, 'group_id' => 1], $h)->assertStatus(422);
});

test('a manager keeps a managed list; everyone else cannot write to it and cannot see it as a recipient', function () {
    $child = wapiUser('Child', Preset::Child);
    $manager = wapiUser('Mum');
    $other = wapiUser('Other');
    WishlistManager::factory()->create(['owner_id' => $child->id, 'manager_id' => $manager->id]);

    $this->postJson('/api/v1/wishlist/wishes', ['title' => 'Bike', 'owner_id' => $child->id], wapi($manager))
        ->assertCreated()->assertJsonPath('title', 'Bike');
    $this->postJson('/api/v1/wishlist/wishes', ['title' => 'Bike', 'owner_id' => $child->id], wapi($other))->assertForbidden();

    $this->getJson("/api/v1/wishlist/me?member={$child->id}", wapi($manager))->assertOk()->assertJsonPath('is_manager', true)->assertJsonCount(1, 'wishes');
    $this->getJson("/api/v1/wishlist/me?member={$child->id}", wapi($other))->assertNotFound();
    $this->getJson("/api/v1/wishlist/me?member={$child->id}&group=1", wapi($manager))->assertStatus(422);
});

test('a wish the caller may not edit answers 404 on every owner-side write, like an unknown id', function () {
    $owner = wapiUser();
    $other = wapiUser('Other');
    $wish = Wish::factory()->create(['owner_id' => $owner->id]);
    $h = ['wishlist:read', 'wishlist:write', 'delete'];

    foreach ([
        ['patch', "/api/v1/wishlist/wishes/{$wish->id}", ['title' => 'Mine now']],
        ['delete', "/api/v1/wishlist/wishes/{$wish->id}", []],
        ['post', "/api/v1/wishlist/wishes/{$wish->id}/received", []],
        ['delete', "/api/v1/wishlist/wishes/{$wish->id}/received", []],
    ] as [$verb, $uri, $body]) {
        $real = $this->{$verb.'Json'}($uri, $body, wapi($other, $h))->assertNotFound()->getContent();
        $none = $this->{$verb.'Json'}(str_replace((string) $wish->id, '999999', $uri), $body, wapi($other, $h))->assertNotFound()->getContent();
        expect($real)->toBe($none);
    }
    expect($wish->fresh()->title)->not->toBe('Mine now');
});

test('group lists: gifts group members are recipients, outsiders give; create, rename, members, leave, delete', function () {
    $a = wapiUser('Ada');
    $b = wapiUser('Bert');
    $c = wapiUser('Cyril');

    $group = $this->postJson('/api/v1/wishlist/groups', ['name' => 'Trip', 'mode' => 'gifts', 'member_ids' => [$b->id]], wapi($a))->assertCreated()->json();
    expect($group['mode'])->toBe('gifts')->and(collect($group['members'])->pluck('id')->sort()->values()->all())->toBe(collect([$a->id, $b->id])->sort()->values()->all());

    $this->postJson('/api/v1/wishlist/wishes', ['title' => 'Tent', 'group_id' => $group['id']], wapi($b))->assertCreated();
    $this->getJson("/api/v1/wishlist/me?group={$group['id']}", wapi($a))->assertOk()->assertJsonCount(1, 'wishes')->assertJsonPath('group.id', $group['id']);
    $this->getJson("/api/v1/wishlist/me?group={$group['id']}", wapi($c))->assertNotFound();
    $this->getJson("/api/v1/wishlist/groups/{$group['id']}/list", wapi($a))->assertNotFound();
    $this->getJson("/api/v1/wishlist/groups/{$group['id']}/list", wapi($c))->assertOk()->assertJsonCount(1, 'wishes');

    $this->patchJson("/api/v1/wishlist/groups/{$group['id']}", ['name' => 'Trip 2'], wapi($a))->assertOk()->assertJsonPath('name', 'Trip 2');
    $this->patchJson("/api/v1/wishlist/groups/{$group['id']}", ['mode' => 'shared'], wapi($a))->assertStatus(422);
    $this->patchJson("/api/v1/wishlist/groups/{$group['id']}", ['name' => 'X'], wapi($c))->assertNotFound();

    $this->putJson("/api/v1/wishlist/groups/{$group['id']}/members", ['member_ids' => [$a->id, $b->id, $c->id]], wapi($a))->assertOk()->assertJsonCount(3, 'members');
    $this->putJson("/api/v1/wishlist/groups/{$group['id']}/members", ['member_ids' => [$b->id]], wapi($a))->assertStatus(422);

    $this->deleteJson("/api/v1/wishlist/groups/{$group['id']}/membership", [], wapi($c))->assertNoContent();
    $this->deleteJson("/api/v1/wishlist/groups/{$group['id']}", [], wapi($a))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    $this->deleteJson("/api/v1/wishlist/groups/{$group['id']}", [], wapi($c, ['wishlist:write', 'delete']))->assertNotFound();
    $this->deleteJson("/api/v1/wishlist/groups/{$group['id']}", [], wapi($a, ['wishlist:write', 'delete']))->assertNoContent();
    expect(WishlistGroup::find($group['id']))->toBeNull();
});

test('changing a group mode with confirmation cancels its reservations', function () {
    $a = wapiUser('Ada');
    $giver = wapiUser('Giver');
    $group = WishlistGroup::factory()->withMembers([$a])->create();
    $wish = Wish::factory()->forGroup($group)->create();
    WishReservation::factory()->create(['wish_id' => $wish->id, 'user_id' => $giver->id]);

    $this->patchJson("/api/v1/wishlist/groups/{$group->id}", ['mode' => 'shared', 'confirm_mode_change' => true], wapi($a))
        ->assertOk()->assertJsonPath('mode', 'shared');
    expect(WishReservation::query()->where('wish_id', $wish->id)->count())->toBe(0);
});

test('occasions: list, create, update and delete a custom occasion; only the creator changes it', function () {
    $a = wapiUser('Ada');
    $b = wapiUser('Bert');

    $o = $this->postJson('/api/v1/wishlist/occasions', ['title' => 'Anniversary', 'date' => '2020-05-17', 'yearly' => true], wapi($a))
        ->assertCreated()->json();
    expect($o['month'])->toBe(5)->and($o['day'])->toBe(17)->and($o['year'])->toBeNull()->and($o['can_edit'])->toBeTrue();

    $page = $this->getJson('/api/v1/wishlist/occasions', wapi($b))->assertOk()->json();
    expect(collect($page['custom'])->firstWhere('id', $o['id'])['can_edit'])->toBeFalse();

    $this->patchJson("/api/v1/wishlist/occasions/{$o['id']}", ['title' => 'Party', 'date' => '2026-06-01', 'yearly' => false], wapi($b))->assertForbidden();
    $this->patchJson("/api/v1/wishlist/occasions/{$o['id']}", ['title' => 'Party', 'date' => '2026-06-01', 'yearly' => false], wapi($a))
        ->assertOk()->assertJsonPath('title', 'Party')->assertJsonPath('year', 2026);
    $this->postJson('/api/v1/wishlist/occasions', ['title' => 'Bad', 'date' => '2026-02-31', 'yearly' => false], wapi($a))->assertStatus(422);
    $this->postJson('/api/v1/wishlist/occasions', ['title' => 'Old', 'date' => '1850-02-01', 'yearly' => false], wapi($a))->assertStatus(422);

    $this->deleteJson("/api/v1/wishlist/occasions/{$o['id']}", [], wapi($a, ['wishlist:write']))->assertForbidden();
    $this->deleteJson("/api/v1/wishlist/occasions/{$o['id']}", [], wapi($b, ['wishlist:write', 'delete']))->assertForbidden();
    $this->deleteJson("/api/v1/wishlist/occasions/{$o['id']}", [], wapi($a, ['wishlist:write', 'delete']))->assertNoContent();
    expect(WishOccasion::find($o['id']))->toBeNull();
});

test('member dates: self may set, unrelated member gets 404, name day must exist; name-day search works', function () {
    $a = wapiUser('Ada');
    $b = wapiUser('Bert');

    $res = $this->putJson("/api/v1/wishlist/members/{$a->id}/dates", ['birth_date' => '1990-04-02'], wapi($a))->assertOk()->json();
    expect($res['birth_date'])->toBe('1990-04-02')->and($res['nameday'])->toBeNull();
    $this->putJson("/api/v1/wishlist/members/{$a->id}/dates", ['birth_date' => '1990-04-02'], wapi($b))->assertNotFound();
    $this->putJson("/api/v1/wishlist/members/{$a->id}/dates", ['birth_date' => '2999-01-01'], wapi($a))->assertStatus(422);
    $this->putJson("/api/v1/wishlist/members/{$a->id}/dates", ['nameday' => ['calendar' => 'sk', 'name' => 'Nobody', 'month' => 1, 'day' => 1]], wapi($a))->assertStatus(422);

    $found = $this->getJson('/api/v1/wishlist/namedays?calendar=sk&q=Jan', wapi($a))->assertOk()->json('results');
    expect($found)->not->toBeEmpty();
    $hit = $found[0];
    $this->putJson("/api/v1/wishlist/members/{$a->id}/dates", ['nameday' => $hit + ['calendar' => 'sk']], wapi($a))
        ->assertOk()->assertJsonPath('nameday.name', $hit['name']);
    $this->putJson("/api/v1/wishlist/members/{$a->id}/dates", ['nameday' => null, 'birth_date' => null], wapi($a))
        ->assertOk()->assertJsonPath('nameday', null)->assertJsonPath('birth_date', null);
    $this->getJson('/api/v1/wishlist/namedays?calendar=de&q=Jan', wapi($a))->assertStatus(422);
});

test('givers reserve, co-buy and contribute; a second giver sees the co-buy as the web page shows it', function () {
    $owner = wapiUser('Olga');
    $g1 = wapiUser('Gita');
    $g2 = wapiUser('Hugo');
    $wish = Wish::factory()->create(['owner_id' => $owner->id, 'title' => 'Book']);

    $res = $this->postJson("/api/v1/wishlist/wishes/{$wish->id}/reservation", [], wapi($g1))->assertCreated()->json();
    expect($res['reservation']['is_mine'])->toBeTrue()->and($res['reservation']['cobuy_state'])->toBe('none');
    $this->postJson("/api/v1/wishlist/wishes/{$wish->id}/reservation", [], wapi($g2))->assertStatus(409);

    $this->postJson("/api/v1/wishlist/wishes/{$wish->id}/cobuy", [], wapi($g1))->assertOk()->assertJsonPath('reservation.cobuy_state', 'open');
    $this->putJson("/api/v1/wishlist/wishes/{$wish->id}/contribution", ['amount' => '10,50'], wapi($g2))
        ->assertOk()->assertJsonPath('reservation.i_joined', true)->assertJsonPath('reservation.my_amount', '10.50');
    $this->putJson("/api/v1/wishlist/wishes/{$wish->id}/contribution", ['amount' => '0'], wapi($g2))->assertStatus(422);
    $this->putJson("/api/v1/wishlist/wishes/{$wish->id}/contribution", ['amount' => 'abc'], wapi($g2))->assertStatus(422);

    $list = $this->getJson("/api/v1/wishlist/members/{$owner->id}/list", wapi($g2))->assertOk()->json();
    $row = $list['wishes'][0]['reservation'];
    expect($row['organizer']['name'])->toBe('Gita')->and($row['is_mine'])->toBeFalse()->and($row['people'])->toBe(2)->and($row['pledged'])->toBe('10.50')
        ->and($list['can_reserve'])->toBeTrue();

    $shop = $this->getJson('/api/v1/wishlist/gift-shopping', wapi($g2))->assertOk()->json('groups');
    expect($shop)->toHaveCount(1)->and($shop[0]['items'][0]['wish_id'])->toBe($wish->id)->and($shop[0]['items'][0]['my_amount'])->toBe('10.50');

    $this->deleteJson("/api/v1/wishlist/wishes/{$wish->id}/contribution", [], wapi($g2))->assertNoContent();
    $this->deleteJson("/api/v1/wishlist/wishes/{$wish->id}/contribution", [], wapi($g1))->assertStatus(409);
    $this->deleteJson("/api/v1/wishlist/wishes/{$wish->id}/cobuy", [], wapi($g1))->assertOk()->assertJsonPath('reservation.cobuy_state', 'closed');
    $this->deleteJson("/api/v1/wishlist/wishes/{$wish->id}/reservation", [], wapi($g2))->assertForbidden();
    $this->deleteJson("/api/v1/wishlist/wishes/{$wish->id}/reservation", [], wapi($g1))->assertNoContent();
    expect(WishReservation::query()->where('wish_id', $wish->id)->count())->toBe(0)->and(WishContribution::query()->count())->toBe(0);
});

test('giver capabilities answer one identical 404 for own, managed, gifts-group and unknown wishes', function () {
    $owner = wapiUser('Olga');
    $manager = wapiUser('Milan');
    WishlistManager::factory()->create(['owner_id' => $owner->id, 'manager_id' => $manager->id]);
    $a = wapiUser('Ada');
    $group = WishlistGroup::factory()->withMembers([$a])->create();
    $own = Wish::factory()->create(['owner_id' => $owner->id]);
    $inGroup = Wish::factory()->forGroup($group)->create();
    $reserved = Wish::factory()->create(['owner_id' => $owner->id]);
    WishReservation::factory()->create(['wish_id' => $reserved->id, 'user_id' => wapiUser('Gita')->id]);

    $cases = [[$owner, $own->id], [$owner, $reserved->id], [$manager, $own->id], [$a, $inGroup->id]];
    foreach ($cases as [$caller, $id]) {
        foreach ([['post', 'reservation', []], ['delete', 'reservation', []], ['post', 'cobuy', []], ['delete', 'cobuy', []], ['put', 'contribution', ['amount' => '5']], ['delete', 'contribution', []]] as [$verb, $path, $body]) {
            $real = $this->{$verb.'Json'}("/api/v1/wishlist/wishes/$id/$path", $body, wapi($caller))->assertNotFound()->getContent();
            $none = $this->{$verb.'Json'}("/api/v1/wishlist/wishes/999999/$path", $body, wapi($caller))->assertNotFound()->getContent();
            expect($real)->toBe($none);
        }
    }
    expect(WishReservation::query()->count())->toBe(1);
});

test('giver list views are 404 for the recipient side: own list, managed list, unknown member, own gifts group', function () {
    $owner = wapiUser('Olga');
    $manager = wapiUser('Milan');
    WishlistManager::factory()->create(['owner_id' => $owner->id, 'manager_id' => $manager->id]);
    $noModule = User::factory()->create();

    $this->getJson("/api/v1/wishlist/members/{$owner->id}/list", wapi($owner))->assertNotFound();
    $this->getJson("/api/v1/wishlist/members/{$owner->id}/list", wapi($manager))->assertNotFound();
    $this->getJson('/api/v1/wishlist/members/999999/list', wapi($manager))->assertNotFound();
    $this->getJson("/api/v1/wishlist/members/{$noModule->id}/list", wapi($manager))->assertNotFound();
    $this->getJson('/api/v1/wishlist/groups/999999/list', wapi($manager))->assertNotFound();
    $this->getJson("/api/v1/wishlist/members/{$manager->id}/list", wapi($owner))->assertOk();
});

test('a shared group member sees reservations of the group as a giver and may edit its wishes', function () {
    $a = wapiUser('Ada');
    $outsider = wapiUser('Out');
    $group = WishlistGroup::factory()->shared()->withMembers([$a])->create();
    $wish = Wish::factory()->forGroup($group)->create(['title' => 'Sofa']);

    $this->postJson("/api/v1/wishlist/wishes/{$wish->id}/reservation", [], wapi($a))->assertCreated();
    $this->getJson("/api/v1/wishlist/groups/{$group->id}/list", wapi($a))->assertOk()->assertJsonPath('wishes.0.reservation.is_mine', true);
    $this->getJson("/api/v1/wishlist/groups/{$group->id}/list", wapi($outsider))->assertNotFound();
    $this->patchJson("/api/v1/wishlist/wishes/{$wish->id}", ['title' => 'Big sofa'], wapi($a))->assertOk();
    $this->postJson("/api/v1/wishlist/wishes/{$wish->id}/reservation", [], wapi($outsider))->assertNotFound();
});

test('wish outputs carry has_image on both sides and never an address', function () {
    $owner = wapiUser('Olga');
    $giver = wapiUser('Gita', Preset::Child);
    $wish = Wish::factory()->create(['owner_id' => $owner->id]);

    $own = fn () => collect($this->getJson('/api/v1/wishlist/me', wapi($owner, ['wishlist:read']))->assertOk()->json('wishes'))->firstWhere('id', $wish->id);
    $given = fn () => collect($this->getJson("/api/v1/wishlist/members/{$owner->id}/list", wapi($giver, ['wishlist:read']))->assertOk()->json('wishes'))->firstWhere('id', $wish->id);
    expect($own()['has_image'])->toBeFalse()->and($given()['has_image'])->toBeFalse();

    $wish->forceFill(['image_path' => 'wish-images/x/a-full.jpg', 'thumb_path' => 'wish-images/x/a-thumb.jpg', 'image_status' => 'ready'])->save();
    expect($own()['has_image'])->toBeTrue()->and($given()['has_image'])->toBeTrue()
        ->and(json_encode($own()))->not->toContain('wish-images')->not->toContain('image_path')->not->toContain('thumb_url');
});
