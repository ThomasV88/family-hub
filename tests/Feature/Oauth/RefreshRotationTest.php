<?php

use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\Tokens\ApiTokenService;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use Defuse\Crypto\Crypto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Tests\Support\McpClient;
use Tests\Support\OauthFlow;

beforeEach(fn () => Notification::fake());

function rrMember(): User
{
    return User::factory()->withPreset(Preset::Parent)->create();
}

/** Status of tools/list with that bearer on the real /mcp route. */
function rrMcp(string $token): int
{
    return (new McpClient(test(), $token))->send('tools/list')->getStatusCode();
}

function rrRotatedAt(string $refreshToken): ?string
{
    return DB::table('oauth_refresh_tokens')->where('id', $refreshToken)->value('rotated_at');
}

/** The refresh token id inside the opaque refresh token string (league encrypts a JSON payload). */
function rrRefreshId(string $refreshToken): string
{
    $payload = json_decode(decryptRefresh($refreshToken), true);

    return $payload['refresh_token_id'];
}

function decryptRefresh(string $token): string
{
    // league uses Defuse with the app key derived from the encryption key (Passport: Passport::tokenEncryptionKey()).
    return Crypto::decryptWithPassword($token, Passport::tokenEncryptionKey(app('encrypter')));
}

test('a refresh returns a new pair, kills the old access token and the new one works', function () {
    $c = OauthFlow::connect($this, rrMember());
    expect(rrMcp($c['access_token']))->toBe(200);

    $r = OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk();

    expect($r->json('access_token'))->not->toBe($c['access_token'])->and($r->json('refresh_token'))->not->toBe($c['refresh_token'])
        ->and(rrMcp($c['access_token']))->toBe(401)
        ->and(rrMcp($r->json('access_token')))->toBe(200)
        ->and(AuditEntry::where('event', 'oauth_refresh_reuse')->count())->toBe(0);
});

test('the same old refresh token within the grace window returns a fresh pair and keeps rotated_at', function () {
    $c = OauthFlow::connect($this, rrMember());
    $first = OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk();
    $id = rrRefreshId($c['refresh_token']);
    $rotated = rrRotatedAt($id);
    expect($rotated)->not->toBeNull();

    $retry = OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk();

    expect($retry->json('refresh_token'))->not->toBe($first->json('refresh_token'))
        ->and(rrRotatedAt($id))->toBe($rotated)
        ->and(rrMcp($retry->json('access_token')))->toBe(200)
        ->and(AuditEntry::where('event', 'oauth_refresh_reuse')->count())->toBe(0);
});

test('a rotated refresh token after the grace revokes the chain and the grant, audited', function () {
    $member = rrMember();
    $c = OauthFlow::connect($this, $member);
    $other = OauthFlow::connect($this, $member, null, 'claude');
    $first = OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk();

    $this->travel(11)->seconds();
    $r = OauthFlow::refresh($this, $c['client_id'], $c['refresh_token']);

    $r->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    // The newest pair is dead too.
    OauthFlow::refresh($this, $c['client_id'], $first->json('refresh_token'))->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    expect(rrMcp($first->json('access_token')))->toBe(401);
    $grant = ApiGrant::where('kind', 'oauth')->where('client_id', $c['client_id'])->sole();
    expect($grant->revoked_at)->not->toBeNull();
    $audit = AuditEntry::where('event', 'oauth_refresh_reuse')->sole();
    expect($audit->meta)->toEqual(['grant' => $grant->id, 'client' => $c['client_id']])
        ->and(json_encode($audit->meta))->not->toContain($c['refresh_token']);
    // Another client of the same member keeps working.
    expect(rrMcp($other['access_token']))->toBe(200);
    OauthFlow::refresh($this, $other['client_id'], $other['refresh_token'])->assertOk();
});

test('the grace window is not extended by retries', function () {
    $c = OauthFlow::connect($this, rrMember());
    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk();

    $this->travel(6)->seconds();
    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk();
    $this->travel(6)->seconds(); // 12 s after the first rotation, 6 s after the retry

    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    expect(AuditEntry::where('event', 'oauth_refresh_reuse')->count())->toBe(1);
});

test('a refresh token revoked by disconnect is invalid_grant with no reuse audit', function () {
    $member = rrMember();
    $c = OauthFlow::connect($this, $member);
    $grant = ApiGrant::where('kind', 'oauth')->sole();
    app(ApiTokenService::class)->revokeOauth($member, $grant);

    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    $this->travel(30)->seconds();
    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);

    expect(AuditEntry::where('event', 'oauth_refresh_reuse')->count())->toBe(0)->and(rrMcp($c['access_token']))->toBe(401);
});

test('a refresh cannot widen the scope', function () {
    $c = OauthFlow::connect($this, rrMember(), ['todo:read']);

    $r = OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'], ['scope' => 'mcp:use finance:read']);

    $r->assertStatus(400)->assertJson(['error' => 'invalid_scope']);
});

test('a refresh after API access was switched off fails and the token is refused', function () {
    $member = rrMember();
    $c = OauthFlow::connect($this, $member);
    $member->forceFill(['api_access' => false])->save();

    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);

    expect(rrMcp($c['access_token']))->toBe(401);
});

test('the admin kill switch off blocks a refresh, and back on it works again', function () {
    $c = OauthFlow::connect($this, rrMember());
    $admin = User::factory()->admin()->create();
    app(ApiAccess::class)->set($admin, ApiAccessMode::Off);

    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);

    app(ApiAccess::class)->set($admin, ApiAccessMode::On);
    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk();
});

test('a garbage refresh token is invalid_grant', function () {
    $c = OauthFlow::connect($this, rrMember());

    OauthFlow::refresh($this, $c['client_id'], 'garbage')->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
});

test('the refresh endpoint logs no tokens', function () {
    $c = OauthFlow::connect($this, rrMember());
    OauthFlow::refresh($this, $c['client_id'], $c['refresh_token'])->assertOk();

    expect(json_encode(AuditEntry::all()->pluck('meta')))->not->toContain($c['refresh_token'])->not->toContain($c['access_token']);
});
