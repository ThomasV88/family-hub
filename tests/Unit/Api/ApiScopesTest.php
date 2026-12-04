<?php

use App\Access\Module;
use App\Api\ApiScopes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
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
    expect(Passport::scopeIds())->toBe(array_keys(ApiScopes::passportScopes()));
});

test('isKnown rejects typos and the wildcard', function () {
    expect(ApiScopes::isKnown('todo:read'))->toBeTrue()
        ->and(ApiScopes::isKnown('todo:raed'))->toBeFalse()
        ->and(ApiScopes::isKnown('*'))->toBeFalse();
});

test('mcp:use is a Passport scope for OAuth clients but never a personal-token scope', function () {
    expect(ApiScopes::isKnown('mcp:use'))->toBeFalse()
        ->and(ApiScopes::MCP_USE)->toBe('mcp:use')
        ->and(array_keys(ApiScopes::passportScopes()))->toBe([...ApiScopes::all(), 'mcp:use'])
        ->and(array_diff(array_keys(ApiScopes::passportScopes()), array_keys(ApiScopes::descriptions())))->toBe([count(ApiScopes::all()) => 'mcp:use']);
});

test('the access token lifetime is 2 minutes on staging, 60 otherwise, and the override wins', function (?string $env, ?string $override, int $expected) {
    $load = function () use ($env, $override) {
        $keys = ['APP_ENV' => $env, 'API_ACCESS_TOKEN_MINUTES' => $override];
        $saved = [];
        foreach ($keys as $key => $value) {
            $saved[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
            } else {
                $_ENV[$key] = $_SERVER[$key] = $value;
                putenv("{$key}={$value}");
            }
        }
        try {
            return (require base_path('config/api.php'))['access_token_minutes'];
        } finally {
            foreach ($saved as $key => [$e, $s, $g]) {
                $e === null ? Arr::forget($_ENV, $key) : $_ENV[$key] = $e;
                $s === null ? Arr::forget($_SERVER, $key) : $_SERVER[$key] = $s;
                $g === false ? putenv($key) : putenv("{$key}={$g}");
            }
        }
    };

    expect($load())->toBe($expected);
})->with([
    'staging default' => ['staging', null, 2],
    'production default' => ['production', null, 60],
    'staging override' => ['staging', '15', 15],
    'production override' => ['production', '5', 5],
]);

test('the oauth and mcp limiters are defined', function () {
    foreach (['oauth-token', 'oauth-register', 'mcp-transport'] as $name) {
        expect(RateLimiter::limiter($name))->not->toBeNull();
    }
});
