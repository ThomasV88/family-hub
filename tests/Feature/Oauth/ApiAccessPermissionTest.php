<?php

use App\Access\AccessGate;
use App\Access\Preset;
use App\Api\Tokens\ApiClientProvisioner;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Support\OauthTokens;

beforeEach(function () {
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
});

function aap18Payload(array $over = []): array
{
    return array_merge(['todo' => 'edit', 'wishlist' => 'edit', 'finance' => 'edit', 'health' => 'none', 'shopping' => 'edit', 'recipes' => 'edit'], $over);
}

function aap18Parent(bool $api = false): User
{
    $user = User::factory()->withPreset(Preset::Parent)->create();
    $user->forceFill(['api_access' => $api])->save();

    return $user;
}

test('the admin switches API access on and off through the permissions save, off revokes oauth grants', function () {
    $admin = User::factory()->admin()->create();
    $member = aap18Parent();

    $this->actingAs($admin)->put("/settings/members/{$member->id}/permissions", aap18Payload(['api_access' => true]))->assertRedirect();
    expect($member->fresh()->api_access)->toBeTrue();
    $row = AuditEntry::where('event', 'member_api_access_changed')->sole();
    expect($row->meta)->toEqual(['member' => $member->id, 'value' => 'on'])->and($row->actor_id)->toBe($admin->id);

    $client = OauthTokens::client();
    $grant = OauthTokens::grant($member, $client, ['mcp:use', 'todo:read']);

    $this->actingAs($admin)->put("/settings/members/{$member->id}/permissions", aap18Payload(['api_access' => false]))->assertRedirect();
    expect($member->fresh()->api_access)->toBeFalse()
        ->and($grant->fresh()->revoked_at)->not->toBeNull()
        ->and(AuditEntry::where('event', 'member_api_access_changed')->latest('id')->first()->meta['value'])->toBe('off')
        ->and(AuditEntry::where('event', 'oauth_grants_revoked')->sole()->meta['reason'])->toBe('api_access_off');
});

test('a still valid oauth token is refused once API access is off', function () {
    $admin = User::factory()->admin()->create();
    $member = aap18Parent(true);
    $client = OauthTokens::client();
    OauthTokens::grant($member, $client, ['mcp:use', 'todo:read']);
    $headers = OauthTokens::headers(OauthTokens::mint($member, $client, ['mcp:use', 'todo:read']));
    $this->getJson('/api/v1/me', $headers)->assertOk();

    // Even with the grant row restored, the live mayUseApi check refuses the call.
    $member->forceFill(['api_access' => false])->save();
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    $this->getJson('/api/v1/me', $headers)->assertUnauthorized();
});

test('a save without the key leaves the flag alone, bad values are refused', function () {
    $admin = User::factory()->admin()->create();
    $member = aap18Parent(true);

    $this->actingAs($admin)->put("/settings/members/{$member->id}/permissions", aap18Payload())->assertRedirect();
    expect($member->fresh()->api_access)->toBeTrue()->and(AuditEntry::where('event', 'member_api_access_changed')->count())->toBe(0);

    $this->actingAs($admin)->putJson("/settings/members/{$member->id}/permissions", aap18Payload(['api_access' => 'yes']))->assertUnprocessable();
    $this->actingAs($admin)->putJson("/settings/members/{$member->id}/permissions", aap18Payload(['api_access' => true, 'is_admin' => true]))->assertUnprocessable();
    expect($member->fresh()->is_admin)->toBeFalse();
});

test('API access cannot be given to a child without sign-in and nothing is stored', function () {
    $admin = User::factory()->admin()->create();
    $child = User::factory()->child()->withPreset(Preset::Child)->create();

    $this->actingAs($admin)->putJson("/settings/members/{$child->id}/permissions", aap18Payload(['api_access' => true, 'todo' => 'view']))->assertUnprocessable();

    expect($child->fresh()->api_access)->toBeFalse()
        ->and(app(AccessGate::class)->forget($child))->toBeNull()
        ->and(AuditEntry::whereIn('event', ['member_api_access_changed', 'permission_changed'])->count())->toBe(0);
});

test('only an admin can save permissions and set the flag', function () {
    $member = aap18Parent();

    $this->actingAs(aap18Parent(true))->put("/settings/members/{$member->id}/permissions", aap18Payload(['api_access' => true]))->assertForbidden();
    expect($member->fresh()->api_access)->toBeFalse();
});

test('access:api and access:bearer rules', function () {
    Route::middleware('web')->get('/__aap18/api', fn () => 'ok')->middleware(['auth', 'access:api'])->name('test.aap18.api');
    Route::middleware('mcp')->put('/mcp', fn () => response()->json(['ok' => true]))->middleware('access:bearer')->name('test.aap18.bearer');

    $this->actingAs(User::factory()->admin()->create())->get('/__aap18/api')->assertOk();
    $this->actingAs(aap18Parent(true))->get('/__aap18/api')->assertOk();
    $this->actingAs(aap18Parent(false))->get('/__aap18/api')->assertForbidden();
    auth()->forgetGuards();
    $this->get('/__aap18/api')->assertRedirect('/login');

    $this->putJson('/mcp')->assertUnauthorized();
    $member = aap18Parent(true);
    $client = OauthTokens::client();
    OauthTokens::grant($member, $client, ['mcp:use']);
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
    $this->putJson('/mcp', [], OauthTokens::headers(OauthTokens::mint($member, $client, ['mcp:use'])))->assertOk();
});

test('the rule fails closed for the bearer marker on a web route', function () {
    Route::middleware('web')->get('/__aap18/bearer', fn () => 'ok')->middleware('access:bearer')->name('test.aap18.webbearer');

    $this->actingAs(User::factory()->admin()->create())->getJson('/__aap18/bearer')->assertUnauthorized();
});

test('applying a preset never changes api_access', function () {
    foreach (Preset::cases() as $preset) {
        $user = User::factory()->withPreset($preset)->create();
        expect($user->fresh()->api_access)->toBeFalse();
    }
    expect(ApiGrant::count())->toBe(0);
});

test('the members payload carries api_access and can_connect', function () {
    $admin = User::factory()->admin()->create();
    $on = aap18Parent(true);
    $off = aap18Parent(false);

    $this->actingAs($admin)->get('/settings/members')->assertInertia(fn ($page) => $page
        ->where('members', fn ($members) => collect($members)->mapWithKeys(fn ($m) => [$m['id'] => [$m['api_access'], $m['can_connect']]])->all() == [
            $on->id => [true, true],
            $off->id => [false, false],
            $admin->id => [false, true],
        ]));
});
