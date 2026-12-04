<?php

use App\Api\Tokens\Lifetime;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\OauthClientProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function oscClient(): string
{
    $id = (string) Str::uuid();
    DB::connection(config('passport.connection'))->table('oauth_clients')->insert([
        'id' => $id, 'name' => 'x', 'redirect_uris' => '[]', 'grant_types' => '[]', 'revoked' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

/** @param array<string, mixed> $over */
function oscOauthGrant(User $user, string $clientId, array $over = []): ApiGrant
{
    return ApiGrant::factory()->create(array_merge([
        'user_id' => $user->id, 'token_id' => null, 'client_id' => $clientId, 'kind' => 'oauth',
        'lifetime' => Lifetime::Unlimited, 'expires_at' => null,
    ], $over));
}

it('keeps personal grants working and rejects a personal grant without a token id', function () {
    $grant = ApiGrant::factory()->create();
    expect($grant->isOauth())->toBeFalse();

    expect(fn () => DB::transaction(fn () => ApiGrant::factory()->create(['token_id' => null])))->toThrow(QueryException::class);
});

it('stores an oauth grant without token id and rejects one without client id', function () {
    $user = User::factory()->create();
    $grant = oscOauthGrant($user, oscClient());
    expect($grant->isOauth())->toBeTrue()->and($grant->token_id)->toBeNull();

    expect(fn () => DB::transaction(fn () => oscOauthGrant($user, oscClient(), ['client_id' => null])))->toThrow(QueryException::class);
});

it('allows one active oauth grant per member and client only', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $client = oscClient();

    $first = oscOauthGrant($user, $client);
    expect(fn () => DB::transaction(fn () => oscOauthGrant($user, $client)))->toThrow(QueryException::class);

    oscOauthGrant($other, $client);
    oscOauthGrant($user, oscClient());

    $first->forceFill(['revoked_at' => now()])->save();
    oscOauthGrant($user, $client);
    expect(ApiGrant::where('client_id', $client)->where('user_id', $user->id)->count())->toBe(2);
});

it('deletes the profile with its client', function () {
    $client = oscClient();
    $profile = new OauthClientProfile;
    $profile->forceFill([
        'client_id' => $client, 'platform' => 'chatgpt', 'display_name' => 'ChatGPT', 'source' => 'dcr',
        'redirect_host' => 'chatgpt.com', 'registered_at' => now(),
    ])->save();
    expect(OauthClientProfile::find($client)->registered_at)->not->toBeNull();

    DB::connection(config('passport.connection'))->table('oauth_clients')->where('id', $client)->delete();
    expect(OauthClientProfile::count())->toBe(0);
});

it('defaults api_access to false and is not mass assignable', function () {
    $user = User::create(['name' => 'A', 'email' => 'osc-a@example.test', 'password' => 'secret-pass-1', 'api_access' => true]);
    expect($user->fresh()->api_access)->toBeFalse();
    expect(User::factory()->create()->fresh()->api_access)->toBeFalse();
});

it('answers mayUseApi from role, flag and sign-in ability', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $flagged = User::factory()->create();
    $flagged->forceFill(['api_access' => true])->save();
    $child = User::factory()->child()->create();
    $child->forceFill(['api_access' => true])->save();
    $disabled = User::factory()->create();
    $disabled->forceFill(['api_access' => true, 'sign_in_disabled' => true])->save();

    expect($admin->mayUseApi())->toBeTrue()
        ->and($member->mayUseApi())->toBeFalse()
        ->and($flagged->fresh()->mayUseApi())->toBeTrue()
        ->and($child->fresh()->mayUseApi())->toBeFalse()
        ->and($disabled->fresh()->mayUseApi())->toBeFalse();
});

it('accepts rotated_at on refresh tokens', function () {
    $db = DB::connection(config('passport.connection'));
    $db->table('oauth_refresh_tokens')->insert(['id' => 'r1', 'access_token_id' => 'a1', 'revoked' => false]);
    $db->table('oauth_refresh_tokens')->insert(['id' => 'r2', 'access_token_id' => 'a2', 'revoked' => true, 'rotated_at' => now()]);
    expect($db->table('oauth_refresh_tokens')->where('id', 'r1')->value('rotated_at'))->toBeNull()
        ->and($db->table('oauth_refresh_tokens')->where('id', 'r2')->value('rotated_at'))->not->toBeNull();
});

it('knows the phase 18 audit events with id-only meta, security group and labels in every language', function () {
    $expected = [
        'member_api_access_changed' => ['member', 'value'],
        'oauth_client_registered' => ['client', 'platform', 'source'],
        'oauth_connected' => ['grant', 'client', 'platform', 'scopes', 'sensitive'],
        'oauth_disconnected' => ['grant', 'holder', 'client'],
        'oauth_grants_revoked' => ['holder', 'count', 'reason'],
        'oauth_refresh_reuse' => ['grant', 'client'],
    ];
    foreach ($expected as $value => $keys) {
        $event = AuditEvent::from($value);
        expect($event->metaKeys())->toBe($keys)->and($event->group())->toBe('security');
        foreach (['en', 'sk', 'pl'] as $locale) {
            $lang = json_decode(file_get_contents(base_path("lang/{$locale}.json")), true);
            expect($lang['audit']['detail'][$value] ?? null)->toBeString()->not->toBe('');
        }
    }
});

it('refuses meta keys outside the allowlist for the new events', function () {
    $actor = User::factory()->admin()->create();
    foreach (['member_api_access_changed', 'oauth_client_registered', 'oauth_connected', 'oauth_disconnected', 'oauth_grants_revoked', 'oauth_refresh_reuse'] as $value) {
        $event = AuditEvent::from($value);
        app(AuditLogger::class)->record($event, $actor, array_fill_keys($event->metaKeys(), 1));
        foreach (['token', 'client_name', 'redirect_uri', 'code'] as $bad) {
            expect(fn () => app(AuditLogger::class)->record($event, $actor, [$bad => 'x']))->toThrow(InvalidArgumentException::class);
        }
    }
    expect(AuditEntry::whereIn('event', ['oauth_connected', 'oauth_refresh_reuse'])->count())->toBe(2);
});
