<?php

use App\Access\Preset;
use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Client;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Tests\Support\OauthTokens;

beforeEach(function () {
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
});

function olgNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function olgMember(): User
{
    $user = User::factory()->withPreset(Preset::Parent)->create();
    $user->forceFill(['api_access' => true])->save();

    return $user;
}

/** Connects a member to a fresh client with one access token and one refresh token. @return array{Client, ApiGrant, string} */
function olgConnect(User $user, string $platform = 'chatgpt'): array
{
    $client = OauthTokens::client($platform);
    $grant = OauthTokens::grant($user, $client, ['mcp:use', 'todo:read']);
    $bearer = OauthTokens::mint($user, $client, ['mcp:use', 'todo:read']);
    $tokenId = Token::query()->where('client_id', $client->getKey())->value('id');
    DB::connection(config('passport.connection'))->table('oauth_refresh_tokens')->insert([
        'id' => bin2hex(random_bytes(20)), 'access_token_id' => $tokenId, 'revoked' => false, 'expires_at' => now()->addDays(30),
    ]);

    return [$client, $grant, $bearer];
}

function olgRevokedTokens(Client $client): array
{
    return [
        Token::query()->where('client_id', $client->getKey())->where('revoked', false)->count(),
        RefreshToken::query()->whereIn('access_token_id', Token::query()->where('client_id', $client->getKey())->pluck('id'))->where('revoked', false)->count(),
    ];
}

test('the holder revokes a grant with all its tokens, other clients stay', function () {
    $user = olgMember();
    [$client, $grant, $bearer] = olgConnect($user);
    [$otherClient, $otherGrant] = olgConnect($user, 'claude');

    app(ApiTokenService::class)->revokeOauth($user, $grant);

    expect($grant->fresh()->revoked_at)->not->toBeNull()
        ->and(olgRevokedTokens($client))->toBe([0, 0])
        ->and(olgRevokedTokens($otherClient))->toBe([1, 1])
        ->and($otherGrant->fresh()->revoked_at)->toBeNull()
        ->and(AuditEntry::where('event', 'oauth_disconnected')->count())->toBe(1);
    $this->getJson('/api/v1/me', OauthTokens::headers($bearer))->assertUnauthorized();
});

test('another member may not revoke, an admin may', function () {
    $user = olgMember();
    [, $grant] = olgConnect($user);

    expect(fn () => app(ApiTokenService::class)->revokeOauth(olgMember(), $grant))->toThrow(AuthorizationException::class);
    app(ApiTokenService::class)->revokeOauth(User::factory()->admin()->create(), $grant);
    expect($grant->fresh()->revoked_at)->not->toBeNull();
});

test('a holder who lost API access may not revoke either', function () {
    $user = olgMember();
    [, $grant] = olgConnect($user);
    $user->forceFill(['api_access' => false])->save();

    expect(fn () => app(ApiTokenService::class)->revokeOauth($user, $grant))->toThrow(AuthorizationException::class);
});

test('revokeAll kills personal and oauth grants', function () {
    $admin = User::factory()->admin()->create();
    $user = olgMember();
    [$client, , $bearer] = olgConnect($user);
    $personal = app(ApiTokenService::class)->issue($user, 'p', ['todo:read'], Lifetime::D30);

    $count = app(ApiTokenService::class)->revokeAll($admin);

    expect($count)->toBe(2)
        ->and(ApiGrant::whereNull('revoked_at')->count())->toBe(0)
        ->and(olgRevokedTokens($client))->toBe([0, 0])
        ->and(AuditEntry::where('event', 'api_tokens_revoked_all')->sole()->meta['count'])->toBe(2)
        ->and(AuditEntry::where('event', 'oauth_grants_revoked')->sole()->meta['reason'])->toBe('disconnect_all');
    $this->getJson('/api/v1/me', OauthTokens::headers($bearer))->assertUnauthorized();
    olgNext();
    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$personal->plainText])->assertUnauthorized();
});

test('revokeAllOauth leaves personal tokens working', function () {
    $admin = User::factory()->admin()->create();
    $user = olgMember();
    olgConnect($user);
    $personal = app(ApiTokenService::class)->issue($user, 'p', ['todo:read'], Lifetime::D30);

    expect(app(ApiTokenService::class)->revokeAllOauth($admin))->toBe(1);
    expect(app(ApiTokenService::class)->revokeAllOauth($admin))->toBe(0);

    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$personal->plainText])->assertOk();
    expect(fn () => app(ApiTokenService::class)->revokeAllOauth($user))->toThrow(AuthorizationException::class);
});

test('demoting an admin revokes the oauth grant they hold', function () {
    $admin = User::factory()->admin()->create();
    [$client, $grant, $bearer] = olgConnect($admin);

    $admin->forceFill(['is_admin' => false, 'api_access' => false])->save();

    expect($grant->fresh()->revoked_at)->not->toBeNull()
        ->and(olgRevokedTokens($client))->toBe([0, 0])
        ->and(AuditEntry::where('event', 'api_tokens_revoked_on_demotion')->count())->toBe(1);
    $this->getJson('/api/v1/me', OauthTokens::headers($bearer))->assertUnauthorized();
});

test('revokeOauthFor returns the count and writes one audit row with the reason', function () {
    $user = olgMember();
    olgConnect($user);
    olgConnect($user, 'claude');

    expect(app(ApiTokenService::class)->revokeOauthFor($user, null, 'api_access_off'))->toBe(2)
        ->and(app(ApiTokenService::class)->revokeOauthFor($user, null, 'api_access_off'))->toBe(0);

    $rows = AuditEntry::where('event', 'oauth_grants_revoked')->get();
    expect($rows)->toHaveCount(1)->and($rows[0]->meta)->toEqual(['holder' => $user->id, 'count' => 2, 'reason' => 'api_access_off']);
});

test('revokeOauthClient revokes only that pair, returns false when idle and audits nothing', function () {
    $user = olgMember();
    [$client, $grant] = olgConnect($user);
    [$other, $otherGrant] = olgConnect($user, 'claude');

    expect(app(ApiTokenService::class)->revokeOauthClient($user->id, (string) $client->getKey(), 'refresh_reuse'))->toBeTrue()
        ->and(app(ApiTokenService::class)->revokeOauthClient($user->id, (string) $client->getKey(), 'refresh_reuse'))->toBeFalse()
        ->and($grant->fresh()->revoked_at)->not->toBeNull()
        ->and($otherGrant->fresh()->revoked_at)->toBeNull()
        ->and(olgRevokedTokens($client))->toBe([0, 0])
        ->and(olgRevokedTokens($other))->toBe([1, 1])
        ->and(AuditEntry::query()->whereIn('event', ['oauth_disconnected', 'oauth_grants_revoked'])->count())->toBe(0);
});

test('lists: personal only, oauth for admin or own, refused without API access', function () {
    $admin = User::factory()->admin()->create();
    $user = olgMember();
    $other = olgMember();
    olgConnect($user);
    olgConnect($other);
    app(ApiTokenService::class)->issue($user, 'p', ['todo:read'], Lifetime::D30);
    $service = app(ApiTokenService::class);

    expect($service->list($admin))->toHaveCount(1)->and($service->list($admin)->first()->kind)->toBe('personal')
        ->and($service->listOauth($admin, true))->toHaveCount(2)
        ->and($service->listOauth($admin, true)->first()->holder)->not->toBeNull()
        ->and($service->listOauth($admin, true)->first()->profile)->not->toBeNull()
        ->and($service->listOauth($user, false))->toHaveCount(1)
        ->and($service->listOauth($user, false)->first()->user_id)->toBe($user->id);

    expect(fn () => $service->listOauth($user, true))->toThrow(AuthorizationException::class);
    $user->forceFill(['api_access' => false])->save();
    expect(fn () => $service->listOauth($user, false))->toThrow(AuthorizationException::class);
});
