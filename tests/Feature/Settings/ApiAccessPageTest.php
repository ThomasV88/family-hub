<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\ApiAccess;
use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\ModulePermission;
use App\Models\User;
use App\Support\SettingsSections;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Roles;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(PreventRequestForgery::class);
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
});

function aapAdmin(): User
{
    return User::factory()->admin()->create();
}

it('shows the admin the token list, catalogue, own levels, lifetimes and mode', function () {
    $admin = aapAdmin();
    ModulePermission::create(['user_id' => $admin->id, 'module' => Module::Todo->value, 'level' => AccessLevel::Edit->value]);
    app(ApiTokenService::class)->issue($admin, 'Home script', ['todo:read'], Lifetime::D30);

    $this->actingAs($admin)->get('/settings/api-access')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Settings/ApiAccess', false)
        ->has('tokens', 1)
        ->where('tokens.0.name', 'Home script')
        ->where('tokens.0.holder', $admin->name)
        ->where('tokens.0.scopes', ['todo:read'])
        ->where('tokens.0.lifetime', 'd30')
        ->where('mode', 'on')
        ->where('lifetimes', ['d30', 'd90', 'y1', 'unlimited'])
        ->where('ownLevels.todo', 'edit')
        ->where('ownLevels.health', 'none')
        ->has('scopeCatalogue', 6)
        ->where('scopeCatalogue.5.module', 'health')
        ->where('scopeCatalogue.5.sensitive', true)
        ->where('scopeCatalogue.5.scopes', ['health:read', 'health:write', 'health:documents']));
});

it('gives every non-admin 403 and a guest a redirect on the page', function () {
    $users = Roles::make();
    foreach (['parent', 'child', 'grandparent', 'guestPreset', 'noGrants'] as $role) {
        $this->actingAs($users[$role])->get('/settings/api-access')->assertForbidden();
        $this->app['auth']->forgetGuards();
    }
    $this->get('/settings/api-access')->assertRedirect();
});

it('creates a token and returns it once as no-store JSON', function () {
    $admin = aapAdmin();

    $res = $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => ' Script ', 'scopes' => ['todo:read'], 'lifetime' => 'd90'])
        ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('grant.name', 'Script')->assertJsonPath('grant.scopes', ['todo:read'])->assertJsonPath('grant.lifetime', 'd90');

    expect($res->json('token'))->toBeString()->not->toBe('')
        ->and(ApiGrant::count())->toBe(1);
});

it('adds delete only when allowed and rejects it without a write scope', function () {
    $admin = aapAdmin();
    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'W', 'scopes' => ['todo:write'], 'lifetime' => 'y1', 'allow_delete' => true])
        ->assertCreated()->assertJsonPath('grant.scopes', ['todo:write', 'delete']);
    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'R', 'scopes' => ['todo:read'], 'lifetime' => 'y1', 'allow_delete' => true])
        ->assertStatus(422)->assertJsonValidationErrors('scopes');
});

it('accepts an explicit health scope, an unlimited lifetime, and refuses unknown scopes', function () {
    $admin = aapAdmin();
    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'H', 'scopes' => ['health:read'], 'lifetime' => 'unlimited'])
        ->assertCreated()->assertJsonPath('grant.expires_at', null);
    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'X', 'scopes' => ['todo:read', 'bogus'], 'lifetime' => 'd30'])
        ->assertStatus(422);
    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'X', 'scopes' => ['todo:read'], 'lifetime' => 'forever'])
        ->assertStatus(422);
    expect(ApiGrant::count())->toBe(1);
});

it('does not create a token for a parent', function () {
    $this->actingAs(Roles::make()['parent'])->postJson('/settings/api-access/tokens', ['name' => 'P', 'scopes' => ['todo:read'], 'lifetime' => 'd30'])->assertForbidden();
    expect(ApiGrant::count())->toBe(0);
});

it('needs a recent confirmation to create a token or change the mode', function () {
    $this->useRealSensitiveSession();
    $admin = aapAdmin();
    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'S', 'scopes' => ['todo:read'], 'lifetime' => 'd30'])->assertStatus(423);
    $this->actingAs($admin)->putJson('/settings/api-access/mode', ['mode' => 'off'])->assertStatus(423);
    expect(ApiGrant::count())->toBe(0)->and(app(ApiAccess::class)->mode()->value)->toBe('on');
});

it('never puts the token into the session payload', function () {
    config(['session.driver' => 'database']);
    $admin = aapAdmin();

    $token = $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'S', 'scopes' => ['todo:read'], 'lifetime' => 'd30'])
        ->assertCreated()->json('token');

    $payloads = DB::table('sessions')->pluck('payload')->implode('');
    $parts = explode('.', $token);
    expect($payloads)->not->toContain($parts[1])->not->toContain($parts[2]);
});

it('revokes one token, answers 404 for an unknown one, and revokes all', function () {
    $admin = aapAdmin();
    $service = app(ApiTokenService::class);
    $a = $service->issue($admin, 'A', ['todo:read'], Lifetime::D30)->grant;
    $service->issue($admin, 'B', ['todo:read'], Lifetime::D30);

    $this->actingAs($admin)->delete("/settings/api-access/tokens/{$a->id}")->assertStatus(303)->assertSessionHas('toast.key', 'settings.api.toast.revoked');
    expect($a->fresh()->revoked_at)->not->toBeNull();

    $this->actingAs($admin)->delete('/settings/api-access/tokens/999999')->assertNotFound();

    $this->actingAs($admin)->post('/settings/api-access/tokens/revoke-all')->assertStatus(303)->assertSessionHas('toast.params.count', 1);
    expect(ApiGrant::whereNull('revoked_at')->count())->toBe(0);
});

it('changes the API mode and refuses an unknown mode', function () {
    $admin = aapAdmin();
    $this->actingAs($admin)->put('/settings/api-access/mode', ['mode' => 'sensitive_off'])->assertStatus(303);
    expect(app(ApiAccess::class)->mode()->value)->toBe('sensitive_off');
    $this->actingAs($admin)->putJson('/settings/api-access/mode', ['mode' => 'nope'])->assertStatus(422);
});

it('schedules passport:purge daily', function () {
    $events = collect(app(Schedule::class)->events())->keyBy(fn ($e) => $e->description);

    expect($events['passport-purge']->expression)->toBe('0 0 * * *')
        ->and($events['passport-purge']->command)->toContain('passport:purge --hours=168');
});

it('lists API access in Settings for the administrator only', function () {
    $keys = fn (User $u) => array_column(SettingsSections::for($u), 'key');

    expect($keys(aapAdmin()))->toContain('api_access');
    foreach (['parent', 'child', 'noGrants'] as $role) {
        $user = Roles::make()[$role] ?? null;
        if ($user) {
            expect($keys($user))->not->toContain('api_access');
        }
    }
    expect($keys(User::factory()->create()))->not->toContain('api_access');
});

it('lists every member with live levels and no e-mail address', function () {
    $admin = User::factory()->admin()->create(['name' => 'Mia']);
    $parent = User::factory()->create(['name' => 'Zora']);
    $child = User::factory()->child()->create(['name' => 'Adam']);
    ModulePermission::create(['user_id' => $parent->id, 'module' => Module::Todo->value, 'level' => AccessLevel::View->value]);

    $this->actingAs($admin)->get('/settings/api-access')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->has('members', 3)
        ->where('members.0.name', 'Adam')
        ->where('members.0.canHold', false)
        ->where('members.0.isSelf', false)
        ->where('members.2.name', 'Zora')
        ->where('members.2.canHold', true)
        ->where('members.2.levels.todo', 'view')
        ->where('members.2.levels.health', 'none')
        ->missing('members.0.email')
        ->where('members.1.isSelf', true)
        ->where('ownLevels', fn ($own) => $own['todo'] === 'none')
        ->etc());
    expect($child->canSignIn())->toBeFalse();
});

it('creates a token for another member, who holds it, while the admin created it', function () {
    $admin = aapAdmin();
    $parent = User::factory()->create();

    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'For parent', 'scopes' => ['todo:read'], 'lifetime' => 'd30', 'holder_id' => $parent->id])
        ->assertCreated()->assertJsonPath('grant.holder', $parent->name)->assertJsonPath('grant.holderId', $parent->id)->assertJsonPath('grant.createdBy', $admin->name);

    $grant = ApiGrant::query()->firstOrFail();
    expect($grant->user_id)->toBe($parent->id)->and($grant->created_by_id)->toBe($admin->id);

    $this->actingAs($admin)->get('/settings/api-access')->assertInertia(fn (Assert $p) => $p
        ->where('tokens.0.holderId', $parent->id)->where('tokens.0.createdBy', $admin->name));
});

it('defaults the holder to the admin and refuses a holder who cannot sign in or does not exist', function () {
    $admin = aapAdmin();
    $child = User::factory()->child()->create();

    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'Own', 'scopes' => ['todo:read'], 'lifetime' => 'd30'])
        ->assertCreated()->assertJsonPath('grant.holderId', $admin->id)->assertJsonPath('grant.createdBy', $admin->name);
    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'Kid', 'scopes' => ['todo:read'], 'lifetime' => 'd30', 'holder_id' => $child->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['holder_id'])->assertJsonPath('errors.holder_id.0', 'api.tokens.error.holder');
    $this->actingAs($admin)->postJson('/settings/api-access/tokens', ['name' => 'Ghost', 'scopes' => ['todo:read'], 'lifetime' => 'd30', 'holder_id' => 999999])
        ->assertUnprocessable()->assertJsonValidationErrors(['holder_id']);
    expect(ApiGrant::count())->toBe(1);
});

it('does not let a parent create a token for someone else', function () {
    $users = Roles::make();
    $this->actingAs($users['parent'])->postJson('/settings/api-access/tokens', ['name' => 'X', 'scopes' => ['todo:read'], 'lifetime' => 'd30', 'holder_id' => $users['child']->id])->assertForbidden();
    expect(ApiGrant::count())->toBe(0);
});
