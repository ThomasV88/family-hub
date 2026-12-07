<?php

use App\Models\WishReservation;
use App\Wishlist\Groups\GroupMode;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApiActor;
use Tests\Support\WishlistPrivacy;

// The wishlist reservation leak scenarios (ReservationPrivacyTest, GroupReservationPrivacyTest) replayed through the API:
// the recipient side must observe nothing about a reservation, and every giver-side capability must hide the recipient's own wishes.

/** @return list<array{string, string, array<string, mixed>}> every giver-side wish capability: verb, path suffix, body */
function wlkGiverWrites(): array
{
    return [
        ['post', 'reservation', []],
        ['delete', 'reservation', []],
        ['post', 'cobuy', []],
        ['delete', 'cobuy', []],
        ['put', 'contribution', ['amount' => '12,50']],
        ['delete', 'contribution', []],
    ];
}

function wlkAssertClean(array $captures): void
{
    foreach ($captures as $key => $body) {
        $scan = WishlistPrivacy::scannable($body);
        expect($scan)->not->toContain('7777', "canary amount in $key")
            ->and($scan)->not->toContain('Gita Giver', "giver name in $key")
            ->and($scan)->not->toContain('reservation', "reservation marker in $key")
            ->and($scan)->not->toContain('cobuy', "co-buy marker in $key")
            ->and($scan)->not->toContain('contribut', "contribution marker in $key");
    }
}

/** The canary giver's name is also a member name, so it may appear in member lists; reservation data never may. */
function wlkAssertNoCanaryOutsideMembers(array $captures): void
{
    foreach ($captures as $key => $body) {
        if (str_contains($key, '/occasions')) {
            continue;
        }
        expect(WishlistPrivacy::scannable($body))->not->toContain(WishlistPrivacy::CANARY_NAME, "canary name in $key");
    }
}

it('shows the recipient side of a personal list nothing of a reservation through the API', function (string $side) {
    $ctx = WishlistPrivacy::scenario();
    $viewer = $ctx[$side];

    $before = WishlistPrivacy::captureApi($this, $viewer, $ctx);
    $auditBefore = DB::table('audit_logs')->where('event', '!=', 'api.call')->count();

    WishlistPrivacy::seedReservationWithCoBuy($ctx['wish'], $ctx['giver'], $ctx['giver2']);
    expect(DB::table('audit_logs')->where('event', '!=', 'api.call')->count())->toBe($auditBefore);

    $after = WishlistPrivacy::captureApi($this, $viewer, $ctx);

    expect($after)->toEqual($before)
        ->and(collect($after)->filter(fn ($b, $k) => str_ends_with($k, '/wishlist/me') && str_starts_with($b, "200\n\n{")))->not->toBeEmpty()
        ->and($after['/api/v1/wishlist/members/'.$ctx['owner']->id.'/list'])->toStartWith("404\n");
    wlkAssertClean($after);
    wlkAssertNoCanaryOutsideMembers($after);
    expect(WishlistPrivacy::scannable($after['/api/v1/wishlist/occasions']))->not->toContain('7777');
})->with(['owner', 'manager']);

it('issues no reservation SQL for the recipient-side list reads', function (string $side) {
    $ctx = WishlistPrivacy::scenario();
    WishlistPrivacy::seedReservationWithCoBuy($ctx['wish'], $ctx['giver'], $ctx['giver2']);
    $headers = ApiActor::headers($ctx[$side], ['wishlist:read']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/api/v1/wishlist/me', $headers)->assertOk();
    $this->getJson('/api/v1/wishlist/me?member='.$ctx['owner']->id, $headers)->assertOk();
    $this->getJson('/api/v1/wishlist/occasions', $headers)->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
    DB::disableQueryLog();

    expect($queries->filter(fn ($q) => str_contains($q, 'wish_reservations') || str_contains($q, 'wish_contributions'))->all())->toBe([]);
})->with(['owner', 'manager']);

it('shows gifts-group members nothing of a reservation through the API', function (string $side) {
    $ctx = WishlistPrivacy::groupScenario(GroupMode::Gifts);
    $viewer = $ctx[$side];

    $before = WishlistPrivacy::captureApi($this, $viewer, $ctx);
    WishlistPrivacy::seedReservationWithCoBuy($ctx['wish'], $ctx['giver'], $ctx['giver2']);
    $after = WishlistPrivacy::captureApi($this, $viewer, $ctx);

    expect($after)->toEqual($before)
        ->and($after['/api/v1/wishlist/me?group='.$ctx['group']->id])->toStartWith("200\n")
        ->and($after['/api/v1/wishlist/groups/'.$ctx['group']->id.'/list'])->toStartWith("404\n");
    wlkAssertClean($after);
    wlkAssertNoCanaryOutsideMembers($after);
})->with(['memberA', 'memberB']);

it('keeps a shared-group non-member out through the API, and shows members the reservation only on the giver group view', function () {
    $ctx = WishlistPrivacy::groupScenario(GroupMode::Shared);
    $outsider = $ctx['giver2'];
    $groupList = '/api/v1/wishlist/groups/'.$ctx['group']->id.'/list';

    $before = WishlistPrivacy::captureApi($this, $outsider, $ctx);
    $memberBefore = WishlistPrivacy::captureApi($this, $ctx['memberA'], $ctx);
    WishlistPrivacy::seedReservationWithCoBuy($ctx['wish'], $ctx['giver'], $ctx['giver2']);
    $after = WishlistPrivacy::captureApi($this, $outsider, $ctx);
    $memberAfter = WishlistPrivacy::captureApi($this, $ctx['memberA'], $ctx);

    // The outsider sees nothing change; the group list is a 404 before and after.
    expect($after)->toEqual($before)->and($after[$groupList])->toStartWith("404\n");
    wlkAssertClean([$groupList => $after[$groupList]]);

    // A member is on the giver side of a shared list by design: only that view changes (as on the web), and it shows the names.
    $changed = array_keys(array_filter($memberAfter, fn ($body, $key) => $body !== $memberBefore[$key], ARRAY_FILTER_USE_BOTH));
    expect($changed)->toBe([$groupList])
        ->and($memberAfter['/api/v1/wishlist/me?group='.$ctx['group']->id])->toStartWith("404\n");
    $scan = WishlistPrivacy::scannable($memberAfter[$groupList]);
    expect($scan)->toContain(WishlistPrivacy::CANARY_NAME)->and($scan)->toContain('Gita Giver')->and($scan)->toContain('7777');
});

it('answers every giver-side capability on the recipient own wishes like an unknown id, with and without a reservation', function (string $side) {
    $ctx = WishlistPrivacy::scenario();
    $viewer = $ctx[$side];

    $run = function () use ($ctx, $viewer): array {
        $out = [];
        foreach (wlkGiverWrites() as [$verb, $path, $body]) {
            foreach ([$ctx['wish']->id, $ctx['twin']->id, 999999] as $id) {
                app('auth')->forgetGuards();
                app()->forgetScopedInstances();
                app('cache')->store()->flush();
                $response = $this->{$verb.'Json'}("/api/v1/wishlist/wishes/$id/$path", $body, ApiActor::headers($viewer, ['wishlist:read', 'wishlist:write']));
                $out["$verb $path ".($id === 999999 ? 'unknown' : 'own')."#$id"] = $response;
            }
        }

        return $out;
    };

    $without = $run();
    WishlistPrivacy::seedReservationWithCoBuy($ctx['wish'], $ctx['giver'], $ctx['giver2']);
    $with = $run();

    foreach ($with as $key => $response) {
        $response->assertNotFound();
        $without[$key]->assertNotFound();
        expect($response->getContent())->toBe($without[$key]->getContent(), $key);
    }
    $unknownBodies = collect($with)->filter(fn ($r, $k) => str_contains($k, 'unknown'))->map(fn ($r) => $r->getContent())->unique();
    expect($unknownBodies)->toHaveCount(1)
        ->and(collect($with)->map(fn ($r) => $r->getContent())->unique())->toHaveCount(1)
        ->and(WishReservation::query()->count())->toBe(1);
})->with(['owner', 'manager']);

it('answers every giver-side capability on a gifts-group wish like an unknown id for a member', function () {
    $ctx = WishlistPrivacy::groupScenario(GroupMode::Gifts);
    WishlistPrivacy::seedReservationWithCoBuy($ctx['wish'], $ctx['giver'], $ctx['giver2']);
    $unknown = null;

    foreach (wlkGiverWrites() as [$verb, $path, $body]) {
        foreach ([$ctx['wish']->id, 999999] as $id) {
            app('auth')->forgetGuards();
            app()->forgetScopedInstances();
            app('cache')->store()->flush();
            $response = $this->{$verb.'Json'}("/api/v1/wishlist/wishes/$id/$path", $body, ApiActor::headers($ctx['memberA'], ['wishlist:read', 'wishlist:write']))->assertNotFound();
            $unknown ??= $response->getContent();
            expect($response->getContent())->toBe($unknown);
        }
    }
    expect(WishReservation::query()->count())->toBe(1);
});
