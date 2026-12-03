<?php

use App\Access\Module;
use App\Api\ApiScopes;
use Laravel\Passport\Passport;
use Tests\TestCase;

uses(TestCase::class);

test('the vocabulary is generated from Module in the published order', function () {
    expect(ApiScopes::all())->toBe([
        'todo:read', 'todo:write', 'shopping:read', 'shopping:write', 'recipes:read', 'recipes:write',
        'wishlist:read', 'wishlist:write', 'finance:read', 'finance:write', 'health:read', 'health:write',
        'health:documents', 'delete',
    ]);
});

test('every Module case has read and write scopes', function () {
    foreach (Module::cases() as $module) {
        expect(ApiScopes::all())->toContain(ApiScopes::read($module), ApiScopes::write($module));
    }
});

test('sensitive scopes are finance and health including documents', function () {
    expect(ApiScopes::sensitive())->toBe(['finance:read', 'finance:write', 'health:read', 'health:write', 'health:documents']);
    expect(ApiScopes::forModule(Module::Health))->toContain('health:documents');
    expect(ApiScopes::forModule(Module::Todo))->not->toContain('health:documents');
});

test('descriptions cover exactly the vocabulary and Passport knows it after boot', function () {
    expect(array_keys(ApiScopes::descriptions()))->toBe(ApiScopes::all());
    foreach (ApiScopes::descriptions() as $text) {
        expect($text)->toBeString()->not->toBeEmpty();
    }
    expect(Passport::scopeIds())->toBe(ApiScopes::all());
});

test('isKnown rejects typos and the wildcard', function () {
    expect(ApiScopes::isKnown('todo:read'))->toBeTrue()
        ->and(ApiScopes::isKnown('todo:raed'))->toBeFalse()
        ->and(ApiScopes::isKnown('*'))->toBeFalse();
});
