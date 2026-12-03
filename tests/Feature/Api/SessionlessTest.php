<?php

use App\Access\Preset;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\ApiActor;

beforeEach(function () {
    config(['session.driver' => 'database']);
});

function apiParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
}

test('a valid token gets the whoami shape, no-store, no cookie, no session row and one audit row', function () {
    $parent = apiParent();
    $headers = ApiActor::headers($parent, ['todo:read']);
    $sessions = DB::table('sessions')->count();

    $response = $this->getJson('/api/v1/me', $headers)->assertOk();

    $response->assertJsonPath('holder.id', $parent->id)
        ->assertJsonPath('holder.name', $parent->name)
        ->assertJsonPath('locale', 'en')
        ->assertJsonPath('scopes', ['todo:read'])
        ->assertJsonPath('modules.todo', ['level' => 'edit', 'access' => 'read'])
        ->assertJsonPath('modules.finance.access', 'none');
    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->getCookies())->toBe([])
        ->and($response->headers->has('Set-Cookie'))->toBeFalse()
        ->and(DB::table('sessions')->count())->toBe($sessions)
        ->and(AuditEntry::where('event', 'api_call')->count())->toBe(1);
});

test('an admin without module grants sees none everywhere even with every scope', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->getJson('/api/v1/me', ApiActor::headers($admin, ['todo:read', 'todo:write']))->assertOk();

    expect(collect($response->json('modules'))->pluck('access')->unique()->all())->toBe(['none'])
        ->and($response->json('modules.todo.level'))->toBe('none');
});

test('write scope with edit level reports write', function () {
    $this->getJson('/api/v1/me', ApiActor::headers(apiParent(), ['todo:write']))
        ->assertJsonPath('modules.todo.access', 'write');
});

test('no Authorization header is a 401 envelope with WWW-Authenticate', function () {
    $response = $this->getJson('/api/v1/me')->assertUnauthorized();

    expect($response->json('error.code'))->toBe('unauthenticated')
        ->and($response->headers->get('WWW-Authenticate'))->toBe('Bearer')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

test('a valid web session without a Bearer token is a 401', function () {
    $this->actingAs(apiParent())->getJson('/api/v1/me')->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

test('a Bearer token plus a session cookie ignores the cookie and sets none', function () {
    $headers = ApiActor::headers(apiParent(), ['todo:read']);

    $response = $this->withUnencryptedCookie('fh_session', 'whatever')->withCookie('laravel_token', 'x')
        ->getJson('/api/v1/me', $headers)->assertOk();

    expect($response->headers->has('Set-Cookie'))->toBeFalse();
});

test('the laravel_token cookie alone never authenticates', function () {
    $this->withUnencryptedCookie('laravel_token', 'abc')->getJson('/api/v1/me')->assertUnauthorized();
});

test('malformed Authorization headers are 401', function (string $value) {
    $this->getJson('/api/v1/me', ['Authorization' => $value])->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
})->with(['Bearer', 'Bearer ', 'Basic dXNlcjpwYXNz', 'bearer abc', 'Bearer a b']);

test('a garbage Bearer token is a 401 envelope', function () {
    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer not.a.token'])->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');
});

test('every response is JSON whatever Accept asks for', function () {
    $response = $this->get('/api/v1/me', ['Accept' => 'text/html']);

    $response->assertUnauthorized();
    expect((string) $response->headers->get('Content-Type'))->toContain('application/json');
});

test('an unknown api path is a JSON 404 envelope', function () {
    $response = $this->getJson('/api/v1/nothing-here', ApiActor::headers(apiParent(), ['todo:read']))->assertNotFound();

    expect($response->json('error.code'))->toBe('not_found');
});

test('a wrong method is a JSON envelope, not a stack trace', function () {
    $response = $this->postJson('/api/v1/me', [], ApiActor::headers(apiParent(), ['todo:read']));

    expect($response->json('error.code'))->toBe('not_found')->and($response->status())->toBe(404);
});

test('a route in the api group without a capability answers 403', function () {
    Route::middleware('api')->prefix('api')->get('v1/__nocap', fn () => response()->json(['leak' => true]))->name('api.nocap');

    $response = $this->getJson('/api/v1/__nocap', ApiActor::headers(apiParent(), ['todo:read']))->assertForbidden();

    expect($response->json('error.code'))->toBe('forbidden')->and($response->json('leak'))->toBeNull();
});

test('a route whose capability default does not match its name answers 403', function () {
    Route::middleware('api')->prefix('api')->get('v1/__mismatch', fn () => 'x')->defaults('_capability', 'api_whoami')->name('api.other');

    $this->getJson('/api/v1/__mismatch', ApiActor::headers(apiParent(), ['todo:read']))->assertForbidden();
});

test('every api route is named api.<capability> and has no closure', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/'));

    expect($routes)->not->toBeEmpty();
    foreach ($routes as $route) {
        expect($route->getName())->toStartWith('api.')
            ->and($route->getActionName())->not->toBe('Closure')
            ->and($route->gatherMiddleware())->toContain('capability');
    }
});

test('route:cache works with the api routes', function () {
    try {
        expect(Artisan::call('route:cache'))->toBe(0);
    } finally {
        Artisan::call('route:clear');
    }
});

test('the api group has no session, cookie, csrf or inertia middleware', function () {
    $group = app(Kernel::class)->getMiddlewareGroups()['api'];
    $flat = implode(' ', array_map('strval', $group));

    foreach (['StartSession', 'EncryptCookies', 'HandleInertiaRequests', 'BlockDisabledSignIn', 'AuthenticateSession', 'PreventRequestForgery', 'VerifyCsrfToken'] as $forbidden) {
        expect($flat)->not->toContain($forbidden);
    }
});
