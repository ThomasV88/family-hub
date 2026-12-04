<?php

use App\Access\Preset;
use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Token;
use Tests\Support\OauthTokens;
use Tests\Support\Roles;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(PreventRequestForgery::class);
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
});

function capMember(string $name = 'Peter'): User
{
    $u = User::factory()->withPreset(Preset::Parent)->create(['name' => $name]);
    $u->forceFill(['api_access' => true])->save();

    return $u;
}

/** @return array{ApiGrant, string} */
function capConnect(User $u, array $scopes = ['mcp:use', 'todo:read', 'todo:write', 'health:read', 'health:documents', 'delete']): array
{
    $client = OauthTokens::client();
    $grant = OauthTokens::grant($u, $client, $scopes);

    return [$grant, OauthTokens::mint($u, $client, $scopes)];
}

function capNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    app('auth')->shouldUse('web');
}

it('shows a member only their own apps in the plain shape', function () {
    $me = capMember();
    $other = capMember('Eva');
    [$mine] = capConnect($me);
    capConnect($other);

    $this->actingAs($me)->get('/settings/connected-apps')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Settings/ConnectedApps', false)
        ->where('isAdmin', false)
        ->has('apps', 1)
        ->where('apps.0.id', $mine->id)
        ->where('apps.0.platform', 'chatgpt')
        ->where('apps.0.redirectHost', 'example.test')
        ->where('apps.0.modules.0', ['key' => 'todo', 'sensitive' => false, 'read' => true, 'write' => true])
        ->where('apps.0.modules.1', ['key' => 'health', 'sensitive' => true, 'read' => true, 'write' => false])
        ->where('apps.0.healthDocuments', true)
        ->where('apps.0.delete', true)
        ->where('apps.0.revokedAt', null)
        ->missing('apps.0.holder'));
});

it('never puts token ids, client ids or redirect paths in the props', function () {
    $me = capMember();
    [$grant] = capConnect($me);
    $json = json_encode($this->actingAs($me)->get('/settings/connected-apps')->viewData('page')['props']);

    expect($json)->not->toContain($grant->client_id)
        ->not->toContain('/callback')
        ->not->toContain(Token::query()->value('id'))
        ->not->toContain('mcp:use');
});

it('lets the admin see everyone with holder names', function () {
    $admin = User::factory()->admin()->create();
    capConnect(capMember('Peter'));
    capConnect(capMember('Eva'));

    $this->actingAs($admin)->get('/settings/connected-apps')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('isAdmin', true)->has('apps', 2)->has('apps.0.holder.name')->has('apps.1.holder.name'));
});

it('lists revoked connections for 30 days after the active ones', function () {
    $me = capMember();
    [$old] = capConnect($me);
    [$gone] = capConnect($me);
    $gone->forceFill(['revoked_at' => now()->subDays(40)])->save();
    [$recent] = capConnect($me);
    $recent->forceFill(['revoked_at' => now()->subDays(2)])->save();

    $this->actingAs($me)->get('/settings/connected-apps')->assertInertia(fn (Assert $p) => $p
        ->has('apps', 2)->where('apps.0.id', $old->id)->where('apps.0.revokedAt', null)
        ->where('apps.1.id', $recent->id)->whereNot('apps.1.revokedAt', null));
});

it('disconnects an own grant at once, audited, and the next call fails', function () {
    $me = capMember();
    [$grant, $bearer] = capConnect($me);
    $this->withToken($bearer)->getJson('/api/v1/me')->assertOk();
    capNext();

    $this->actingAs($me)->delete("/settings/connected-apps/{$grant->id}")->assertRedirect()->assertSessionHas('toast.key', 'settings.connected_apps.toast.disconnected');
    capNext();

    expect($grant->fresh()->revoked_at)->not->toBeNull()
        ->and(Token::query()->where('revoked', false)->count())->toBe(0)
        ->and(AuditEntry::count())->toBeGreaterThan(0);
    $this->flushHeaders();
    $this->withToken($bearer)->getJson('/api/v1/me')->assertUnauthorized();
});

it('answers 404 for another member grant and revokes nothing', function () {
    $me = capMember();
    [$theirs] = capConnect(capMember('Eva'));

    $this->actingAs($me)->delete("/settings/connected-apps/{$theirs->id}")->assertNotFound();
    $this->actingAs($me)->delete('/settings/connected-apps/99999')->assertNotFound();

    expect($theirs->fresh()->revoked_at)->toBeNull();
});

it('lets the admin disconnect any grant and all assistants but not personal tokens', function () {
    $admin = User::factory()->admin()->create();
    $a = capMember('Peter');
    $b = capMember('Eva');
    [$ga] = capConnect($a);
    capConnect($b);
    $personal = app(ApiTokenService::class)->issue($admin, 'Script', ['todo:read'], Lifetime::D30);

    $this->actingAs($admin)->delete("/settings/connected-apps/{$ga->id}")->assertRedirect();
    expect($ga->fresh()->revoked_at)->not->toBeNull();

    $this->actingAs($admin)->post('/settings/connected-apps/revoke-all')->assertRedirect()
        ->assertSessionHas('toast.params.count', 1);

    expect(ApiGrant::query()->where('kind', 'oauth')->whereNull('revoked_at')->count())->toBe(0)
        ->and($personal->grant->fresh()->revoked_at)->toBeNull();
    capNext();
    $this->flushHeaders();
    $this->withToken($personal->plainText)->getJson('/api/v1/me')->assertOk();
});

it('refuses a member with API access on revoke-all and members without it everywhere', function () {
    $me = capMember();
    [$grant] = capConnect($me);
    $this->actingAs($me)->post('/settings/connected-apps/revoke-all')->assertForbidden();
    expect($grant->fresh()->revoked_at)->toBeNull();

    foreach (Roles::make() as $role => $user) {
        if ($user === null || $role === 'admin') {
            continue;
        }
        capNext();
        $this->actingAs($user)->get('/settings/connected-apps')->assertForbidden();
        $this->actingAs($user)->delete("/settings/connected-apps/{$grant->id}")->assertForbidden();
        $this->actingAs($user)->post('/settings/connected-apps/revoke-all')->assertForbidden();
    }
    capNext();
    auth()->logout();
    $this->get('/settings/connected-apps')->assertRedirect('/login');
});
