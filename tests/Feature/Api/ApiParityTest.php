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
        expect(array_keys(require $file))->toBe(['excluded']);
    }
});

it('has all eight capability list classes of the registry', function () {
    $lists = (new ReflectionClassConstant(CapabilityRegistry::class, 'LISTS'))->getValue();

    expect($lists)->toHaveCount(8);
    foreach ($lists as $class) {
        expect(class_exists($class))->toBeTrue("$class is missing");
    }
});
