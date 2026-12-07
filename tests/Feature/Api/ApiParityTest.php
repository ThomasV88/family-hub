<?php

use App\Api\ApiParity;
use App\Api\CapabilityRegistry;
use Tests\Support\EndpointMatrix;

// CAP-04: a new web route without a capability or a reasoned exclusion fails here, naming the route.

function parityWebRoutes(): array
{
    return array_values(array_filter(
        array_keys(EndpointMatrix::all()),
        fn (string $name) => ! str_starts_with($name, 'api.'),
    ));
}

function parityDiff(): array
{
    return ApiParity::diff(parityWebRoutes(), ApiParity::covered(), ApiParity::excluded());
}

it('accounts for every web route as covered, excluded with a reason (strict, no pending)', function () {
    expect(parityDiff()['uncovered'])->toBe([]);
});

it('keeps covered and excluded disjoint', function () {
    expect(parityDiff()['overlap'])->toBe([]);
});

it('has no stale entries for routes that no longer exist', function () {
    expect(parityDiff()['stale'])->toBe([]);
});

it('gives every exclusion a reason of at least 15 characters', function () {
    expect(parityDiff()['short_reasons'])->toBe([]);
});

it('reports a fake new route as uncovered (sensitivity)', function () {
    $result = ApiParity::diff(
        [...parityWebRoutes(), 'todo.brand_new'],
        ApiParity::covered(),
        ApiParity::excluded(),
    );

    expect($result['uncovered'])->toBe(['todo.brand_new']);
});

it('reports overlap, stale entries and short reasons', function () {
    $result = ApiParity::diff(['a', 'b'], ['a'], ['a' => 'too short', 'gone' => 'a long enough reason']);

    expect($result['overlap'])->toBe(['a'])
        ->and($result['stale'])->toBe(['gone'])
        ->and($result['short_reasons'])->toBe(['a']);
});

it('excludes the administration, auth and share-link routes', function () {
    $excluded = array_keys(ApiParity::excluded());

    expect($excluded)->toContain('settings.members.permissions.update', 'shopping.shared.show', 'login', 'invite.accept');
});

it('has no pending mechanism any more', function () {
    expect(method_exists(ApiParity::class, 'pending'))->toBeFalse();
    foreach (glob(app_path('Api/Parity/*.php')) as $file) {
        if (basename($file) === 'mcp-exclusions.php') {
            continue; // phase 18: a flat capability name => reason map, not a web route area (see McpParityTest)
        }
        expect(array_keys(require $file))->toBe(['excluded']);
    }
});

it('has all nine capability list classes of the registry', function () {
    $lists = (new ReflectionClassConstant(CapabilityRegistry::class, 'LISTS'))->getValue();

    expect($lists)->toHaveCount(9);
    foreach ($lists as $class) {
        expect(class_exists($class))->toBeTrue("$class is missing");
    }
});

// Plan 17-32: the owner may keep only share links, administration and non-data entry points excluded.

it('module areas exclude only non-data entry points', function () {
    foreach (['todo', 'shopping', 'finance', 'health-records', 'health-documents'] as $area) {
        expect(array_keys((require app_path("Api/Parity/{$area}.php"))['excluded']))->toBe([], "$area must exclude nothing");
    }
    expect(array_keys((require app_path('Api/Parity/recipes.php'))['excluded']))->toBe(['recipes.create'])
        ->and(array_keys((require app_path('Api/Parity/wishlist.php'))['excluded']))->toBe(['wishlist.share']);
});

it('core excludes no module data route', function () {
    $keys = array_keys((require app_path('Api/Parity/core.php'))['excluded']);

    foreach ($keys as $key) {
        expect($key)->not->toStartWith('todo.')->not->toStartWith('recipes.')->not->toStartWith('wishlist.')
            ->not->toStartWith('finance.')->not->toStartWith('health.');
        if (str_starts_with($key, 'shopping.')) {
            expect(str_starts_with($key, 'shopping.share-links.') || str_starts_with($key, 'shopping.shared.'))->toBeTrue("$key is a shopping data route");
        }
    }
});

it('limits core settings exclusions to administration and account categories', function () {
    $allowed = [
        'settings.api_access', 'settings.invitations.', 'settings.members', 'settings.security', 'settings.ai_agents',
        'settings.ai_calls', 'settings.audit', 'settings.help', 'settings.finance_accounts', 'settings.health_people.',
        'settings.shopping.units.', 'settings.notifications', 'settings.index', 'settings.appearance',
    ];
    $keys = array_keys((require app_path('Api/Parity/core.php'))['excluded']);

    foreach (array_filter($keys, fn ($k) => str_starts_with($k, 'settings.')) as $key) {
        $ok = collect($allowed)->contains(fn ($prefix) => str_starts_with($key, $prefix));
        expect($ok)->toBeTrue("$key is not in an approved administration category");
    }
});

it('gives different exclusion groups different reasons', function () {
    $reasons = ApiParity::excluded();

    expect(count(array_unique($reasons)))->toBeGreaterThanOrEqual(20);
    expect($reasons['settings.api_access.tokens.store'])->not->toBe($reasons['settings.security.policy'])
        ->and($reasons['login'])->not->toBe($reasons['two-factor.enable'])
        ->and($reasons['settings.ai_agents'])->not->toBe($reasons['settings.audit']);
});
