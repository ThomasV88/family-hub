<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\ModulePermission;
use App\Models\User;
use Laravel\Passport\Token;
use Tests\Support\OauthTokens;

/** The test kernel keeps one cached guard user across requests; a real server starts clean per request. */
function oorNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function oorMember(bool $apiAccess = true): User
{
    $user = User::factory()->withPreset(Preset::Parent)->withGrant(Module::Finance, AccessLevel::View)->create();
    $user->forceFill(['api_access' => $apiAccess])->save();

    return $user;
}

/** @param  list<string>  $scopes */
function oorConnect(User $user, array $scopes, string $platform = 'chatgpt'): array
{
    $client = OauthTokens::client($platform);
    $grant = OauthTokens::grant($user, $client, $scopes);

    return [$client, $grant, OauthTokens::headers(OauthTokens::mint($user, $client, $scopes))];
}

test('an oauth token authenticates on REST through its grant', function () {
    $user = oorMember();
    [, , $headers] = oorConnect($user, ['mcp:use', 'todo:read']);

    $this->getJson('/api/v1/me', $headers)->assertOk()
        ->assertJsonPath('holder.id', $user->id)
        ->assertJsonPath('scopes', ['mcp:use', 'todo:read']);
});

test('effective scopes are the intersection of token and grant', function () {
    $user = oorMember();
    $client = OauthTokens::client();
    OauthTokens::grant($user, $client, ['mcp:use', 'todo:read']);
    $headers = OauthTokens::headers(OauthTokens::mint($user, $client, ['mcp:use', 'todo:read', 'todo:write']));

    $this->getJson('/api/v1/me', $headers)->assertOk()->assertJsonPath('scopes', ['mcp:use', 'todo:read']);
    oorNext();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'x'], $headers)->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
});

test('no grant or a revoked grant is a 401, a refreshed token id finds the same grant', function () {
    $user = oorMember();
    $client = OauthTokens::client();
    $headers = OauthTokens::headers(OauthTokens::mint($user, $client, ['mcp:use', 'todo:read']));
    $this->getJson('/api/v1/me', $headers)->assertUnauthorized();

    $grant = OauthTokens::grant($user, $client, ['mcp:use', 'todo:read']);
    oorNext();
    $this->getJson('/api/v1/me', $headers)->assertOk();

    $second = OauthTokens::headers(OauthTokens::mint($user, $client, ['mcp:use', 'todo:read']));
    oorNext();
    $this->getJson('/api/v1/me', $second)->assertOk();
    expect(ApiGrant::where('kind', 'oauth')->count())->toBe(1);

    $grant->forceFill(['revoked_at' => now()])->save();
    oorNext();
    $this->getJson('/api/v1/me', $second)->assertUnauthorized();
});

test('a member without API access is refused, an admin is not', function () {
    $user = oorMember(false);
    [, , $headers] = oorConnect($user, ['mcp:use', 'todo:read']);
    $this->getJson('/api/v1/me', $headers)->assertUnauthorized();

    $admin = User::factory()->admin()->create();
    [, , $adminHeaders] = oorConnect($admin, ['mcp:use', 'todo:read']);
    oorNext();
    $this->getJson('/api/v1/me', $adminHeaders)->assertOk();
});

test('the kill switch blocks oauth calls and sensitive_off blocks finance', function () {
    $user = oorMember();
    [, , $headers] = oorConnect($user, ['mcp:use', 'todo:read', 'finance:read']);
    $admin = User::factory()->admin()->create();

    app(ApiAccess::class)->set($admin, ApiAccessMode::SensitiveOff);
    oorNext();
    $this->getJson('/api/v1/finance/accounts', $headers)->assertForbidden()->assertJsonPath('error.code', 'api_sensitive_disabled');

    app(ApiAccess::class)->set($admin, ApiAccessMode::Off);
    oorNext();
    $this->getJson('/api/v1/me', $headers)->assertForbidden()->assertJsonPath('error.code', 'api_disabled');
});

test('the member live module level still applies', function () {
    $user = oorMember();
    [, , $headers] = oorConnect($user, ['mcp:use', 'todo:read']);
    ModulePermission::where('user_id', $user->id)->where('module', Module::Todo->value)->update(['level' => AccessLevel::None->value]);

    $this->getJson('/api/v1/todo/tasks', $headers)->assertForbidden()->assertJsonPath('error.code', 'forbidden');
});

test('the audit row of an oauth call carries the platform as client and via rest', function () {
    $user = oorMember();
    [, , $headers] = oorConnect($user, ['mcp:use', 'todo:read'], 'claude');

    $this->getJson('/api/v1/todo/tasks', $headers)->assertOk();

    $row = AuditEntry::where('event', 'api_call')->latest('id')->firstOrFail();
    expect($row->meta['client'])->toBe('claude')->and($row->meta['via'])->toBe('rest');
});

test('a revoked oauth access token row is refused by the guard', function () {
    $user = oorMember();
    [$client, , $headers] = oorConnect($user, ['mcp:use', 'todo:read']);
    Token::query()->where('client_id', $client->getKey())->update(['revoked' => true]);

    $this->getJson('/api/v1/me', $headers)->assertUnauthorized();
});
