<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\IssuedToken;
use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\ModulePermission;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
});

/** The test kernel keeps one app (and one cached guard user) across requests; a real server starts clean per request. */
function nextRequest(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function lifecycleParent(string $locale = 'en'): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => $locale]);
}

function lifecycleToken(User $user, array $scopes = ['todo:read']): IssuedToken
{
    return app(ApiTokenService::class)->issue($user, 'lifecycle', $scopes, Lifetime::D30);
}

function bearer(IssuedToken $token): array
{
    return ['Authorization' => 'Bearer '.$token->plainText, 'Accept' => 'application/json'];
}

test('revoking a token takes effect on the next call', function () {
    $admin = User::factory()->admin()->create();
    $token = lifecycleToken(lifecycleParent());

    $this->getJson('/api/v1/me', bearer($token))->assertOk();

    app(ApiTokenService::class)->revoke($admin, $token->grant);
    nextRequest();

    $this->getJson('/api/v1/me', bearer($token))->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
});

test('the grant own expiry ends the token although the JWT is still valid', function () {
    $token = lifecycleToken(lifecycleParent());
    $this->getJson('/api/v1/me', bearer($token))->assertOk();

    ApiGrant::whereKey($token->grant->getKey())->update(['expires_at' => now()->subMinute()]);
    nextRequest();

    $this->getJson('/api/v1/me', bearer($token))->assertUnauthorized();
});

test('a grant row that is gone ends the token', function () {
    $token = lifecycleToken(lifecycleParent());
    ApiGrant::whereKey($token->grant->getKey())->delete();

    $this->getJson('/api/v1/me', bearer($token))->assertUnauthorized();
});

test('a disabled account ends its tokens on the next call', function () {
    $user = lifecycleParent();
    $token = lifecycleToken($user);
    $this->getJson('/api/v1/me', bearer($token))->assertOk();

    $user->forceFill(['sign_in_disabled' => true])->save();
    nextRequest();

    $this->getJson('/api/v1/me', bearer($token))->assertUnauthorized();
});

test('the kill switch off blocks everything with api_disabled, sensitive_off does not block /me', function () {
    $admin = User::factory()->admin()->create();
    $token = lifecycleToken(lifecycleParent());

    app(ApiAccess::class)->set($admin, ApiAccessMode::SensitiveOff);
    nextRequest();
    $this->getJson('/api/v1/me', bearer($token))->assertOk();

    app(ApiAccess::class)->set($admin, ApiAccessMode::Off);
    nextRequest();
    $this->getJson('/api/v1/me', bearer($token))->assertForbidden()->assertJsonPath('error.code', 'api_disabled');

    app(ApiAccess::class)->set($admin, ApiAccessMode::On);
    nextRequest();
    $this->getJson('/api/v1/me', bearer($token))->assertOk();
});

test('the locale of the holder translates the refusal', function () {
    $admin = User::factory()->admin()->create();
    $token = lifecycleToken(lifecycleParent('pl'));
    app(ApiAccess::class)->set($admin, ApiAccessMode::Off);
    nextRequest();

    $response = $this->getJson('/api/v1/me', bearer($token))->assertForbidden();

    expect($response->json('error.message'))->toBe(__('api.error.api_disabled', [], 'pl'))
        ->not->toBe(__('api.error.api_disabled', [], 'en'));
});

test('a lowered module level shows on the very next call', function () {
    $parent = lifecycleParent();
    $token = lifecycleToken($parent);
    $this->getJson('/api/v1/me', bearer($token))->assertJsonPath('modules.todo', ['level' => 'edit', 'access' => 'read']);

    ModulePermission::where('user_id', $parent->id)->where('module', Module::Todo->value)->update(['level' => AccessLevel::None->value]);
    nextRequest();

    $this->getJson('/api/v1/me', bearer($token))->assertOk()->assertJsonPath('modules.todo', ['level' => 'none', 'access' => 'none']);
});

test('last_used_at is set on the first call and rewritten at most once a minute', function () {
    $token = lifecycleToken(lifecycleParent());
    $id = $token->grant->getKey();
    expect(ApiGrant::find($id)->last_used_at)->toBeNull();

    $this->getJson('/api/v1/me', bearer($token))->assertOk();
    $first = ApiGrant::find($id)->last_used_at;
    expect($first)->not->toBeNull();

    $this->travel(30)->seconds();
    nextRequest();
    $this->getJson('/api/v1/me', bearer($token))->assertOk();
    expect(ApiGrant::find($id)->last_used_at->equalTo($first))->toBeTrue();

    $this->travel(40)->seconds();
    nextRequest();
    $this->getJson('/api/v1/me', bearer($token))->assertOk();
    expect(ApiGrant::find($id)->last_used_at->gt($first))->toBeTrue();
});
