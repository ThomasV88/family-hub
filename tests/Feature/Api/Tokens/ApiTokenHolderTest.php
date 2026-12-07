<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\IssuedToken;
use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\ModulePermission;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApiActor;
use Tests\Support\Roles;

beforeEach(function () {
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
});

function holderBearer(IssuedToken $t): array
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    app('cache')->store()->flush();

    return ['Authorization' => 'Bearer '.ApiActor::settle($t->plainText), 'Accept' => 'application/json'];
}

function holderToken(User $holder, array $scopes = ['todo:read', 'todo:write', 'finance:read']): IssuedToken
{
    $admin = User::factory()->admin()->create();

    return app(ApiTokenService::class)->create($admin, 'for member', $scopes, Lifetime::D30, $holder);
}

test('a child holder gets the Child preset levels: todo works, finance is forbidden', function () {
    $child = User::factory()->withPreset(Preset::Child)->create();
    $token = holderToken($child);

    $this->getJson('/api/v1/todo/tasks', holderBearer($token))->assertOk();
    $this->getJson('/api/v1/finance/transactions', holderBearer($token))->assertForbidden()->assertJsonPath('error.code', 'forbidden');
});

test('a holder without grants is forbidden on modules but whoami works and shows the holder', function () {
    $holder = Roles::make()['noGrants'];
    $token = holderToken($holder);

    $this->getJson('/api/v1/todo/tasks', holderBearer($token))->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    $this->getJson('/api/v1/me', holderBearer($token))->assertOk()->assertJsonPath('holder.id', $holder->id);
});

test('the creating admin has no module grants yet the parent holder token works', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $admin = User::factory()->admin()->create();
    expect(ModulePermission::where('user_id', $admin->id)->count())->toBe(0);
    $token = app(ApiTokenService::class)->create($admin, 'for parent', ['todo:read'], Lifetime::D30, $parent);

    $this->getJson('/api/v1/todo/tasks', holderBearer($token))->assertOk();
    $g = $token->grant->fresh();
    expect($g->user_id)->toBe($parent->id)->and($g->created_by_id)->toBe($admin->id);
});

test('lowering the holder level narrows the token on the next call', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $token = holderToken($parent);
    $this->getJson('/api/v1/finance/transactions', holderBearer($token))->assertOk();

    $parent->modulePermissions()->where('module', Module::Finance->value)->update(['level' => AccessLevel::None]);

    $this->getJson('/api/v1/finance/transactions', holderBearer($token))->assertForbidden();
});

test('api_call rows name the holder as actor and the admin as creator', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $token = holderToken($parent, ['todo:read']);

    $this->getJson('/api/v1/todo/tasks', holderBearer($token))->assertOk();

    $row = AuditEntry::where('event', 'api_call')->latest('id')->firstOrFail();
    expect($row->actor_id)->toBe($parent->id)->and($row->meta['creator'])->toBe($token->grant->created_by_id);
});

test('a holder who cannot sign in is refused at creation and a creation for another member audits holder as target', function () {
    $admin = User::factory()->admin()->create();
    $service = app(ApiTokenService::class);
    $child = User::factory()->create(['email' => null, 'sign_in_disabled' => true, 'password_set' => false]);
    $disabled = User::factory()->create(['sign_in_disabled' => true]);

    foreach ([$child, $disabled] as $bad) {
        try {
            $service->create($admin, 'x', ['todo:read'], Lifetime::D30, $bad);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey('holder');
        }
    }
    expect(ApiGrant::count())->toBe(0);

    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $service->create($admin, 'x', ['todo:read'], Lifetime::D30, $parent);
    $row = AuditEntry::where('event', 'api_token_created')->firstOrFail();
    expect($row->actor_id)->toBe($admin->id)->and($row->target_user_id)->toBe($parent->id)->and($row->meta['holder'])->toBe($parent->id);
});

test('a holder who loses sign-in is refused at call time', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $token = holderToken($parent);
    $this->getJson('/api/v1/todo/tasks', holderBearer($token))->assertOk();

    $parent->forceFill(['sign_in_disabled' => true])->save();

    $this->getJson('/api/v1/todo/tasks', holderBearer($token))->assertUnauthorized();
});

test('any admin may revoke a token another admin created, with the holder as audit target', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $token = holderToken($parent);
    $other = User::factory()->admin()->create();

    app(ApiTokenService::class)->revoke($other, $token->grant);

    $row = AuditEntry::where('event', 'api_token_revoked')->firstOrFail();
    expect($row->actor_id)->toBe($other->id)->and($row->target_user_id)->toBe($parent->id);
});
