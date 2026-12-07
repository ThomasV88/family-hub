<?php

use App\Wishlist\Catalog\ListPage;
use App\Wishlist\Catalog\WishQuery;
use App\Wishlist\Giving\GiverListPage;
use App\Wishlist\Giving\GiverWishQuery;
use App\Wishlist\Groups\GroupMode;
use App\Wishlist\Groups\GroupQuery;
use Illuminate\Http\Request;
use Tests\Support\WishlistPrivacy;

it('shows the owner side only own, managed and gifts-group wishes', function () {
    $s = WishlistPrivacy::scenario();
    $q = app(WishQuery::class);

    expect($q->ownerSideVisible($s['owner'], $s['wish']->id)?->id)->toBe($s['wish']->id)
        ->and($q->ownerSideVisible($s['manager'], $s['wish']->id)?->id)->toBe($s['wish']->id)
        ->and($q->ownerSideVisible($s['giver'], $s['wish']->id))->toBeNull()
        ->and($q->ownerSideVisible($s['owner'], 99999999))->toBeNull()
        ->and($q->find(99999999))->toBeNull();

    $g = WishlistPrivacy::groupScenario(GroupMode::Gifts);
    expect($q->ownerSideVisible($g['memberA'], $g['wish']->id)?->id)->toBe($g['wish']->id)
        ->and($q->ownerSideVisible($g['giver'], $g['wish']->id))->toBeNull();

    $shared = WishlistPrivacy::groupScenario(GroupMode::Shared);
    expect($q->ownerSideVisible($shared['memberA'], $shared['wish']->id))->toBeNull();
});

it('shows the giver side only wishes the giver may reserve', function () {
    $s = WishlistPrivacy::scenario();
    $q = app(GiverWishQuery::class);

    expect($q->giverVisible($s['giver'], $s['wish']->id)?->id)->toBe($s['wish']->id)
        ->and($q->giverVisible($s['owner'], $s['wish']->id))->toBeNull()
        ->and($q->giverVisible($s['manager'], $s['wish']->id))->toBeNull()
        ->and($q->giverVisible($s['giver'], 99999999))->toBeNull();

    $g = WishlistPrivacy::groupScenario(GroupMode::Gifts);
    expect($q->giverVisible($g['giver'], $g['wish']->id)?->id)->toBe($g['wish']->id)
        ->and($q->giverVisible($g['memberA'], $g['wish']->id))->toBeNull();

    $shared = WishlistPrivacy::groupScenario(GroupMode::Shared);
    expect($q->giverVisible($shared['memberA'], $shared['wish']->id)?->id)->toBe($shared['wish']->id)
        ->and($q->giverVisible($shared['giver'], $shared['wish']->id))->toBeNull();
});

it('finds groups only for members through visibleTo', function () {
    $g = WishlistPrivacy::groupScenario(GroupMode::Gifts);
    $q = app(GroupQuery::class);

    expect($q->find($g['group']->id)?->id)->toBe($g['group']->id)
        ->and($q->visibleTo($g['memberA'], $g['group']->id)?->id)->toBe($g['group']->id)
        ->and($q->visibleTo($g['giver'], $g['group']->id))->toBeNull()
        ->and($q->visibleTo($g['memberA'], 99999999))->toBeNull();
});

it('builds the same props from options as from a request', function () {
    $s = WishlistPrivacy::scenario();
    $page = app(ListPage::class);
    $giverPage = app(GiverListPage::class);
    $request = Request::create('/wishlist', 'GET', ['wish' => (string) $s['wish']->id]);

    expect($page->propsFor($s['owner'], $s['owner'], ['wish' => (string) $s['wish']->id]))
        ->toBe($page->props($s['owner'], $s['owner'], $request))
        ->and($giverPage->propsFor($s['owner'], $s['giver'], ['wish' => (string) $s['wish']->id]))
        ->toEqual($giverPage->propsFor($s['owner'], $s['giver'], ['wish' => (string) $s['wish']->id]));

    $g = WishlistPrivacy::groupScenario(GroupMode::Gifts);
    expect($page->groupPropsFor($g['group'], $g['memberA']))->toBe($page->groupProps($g['group'], $g['memberA'], Request::create('/wishlist')))
        ->and($giverPage->groupPropsFor($g['group'], $g['giver']))->toHaveKey('list.viewer_can_reserve');
});
