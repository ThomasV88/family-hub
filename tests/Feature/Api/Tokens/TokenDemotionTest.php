<?php

use App\Access\Preset;
use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\IssuedToken;
use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Token;

beforeEach(function () {
    Notification::fake();
    app(ApiClientProvisioner::class)->ensure();
});

function demoBearer(IssuedToken $t): array
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();

    return ['Authorization' => 'Bearer '.$t->plainText, 'Accept' => 'application/json'];
}

function demoSetup(): array
{
    $a = User::factory()->admin()->create();
    $b = User::factory()->admin()->create();
    $p = User::factory()->withPreset(Preset::Parent)->create();
    $svc = app(ApiTokenService::class);
    $held1 = $svc->create($a, 'h1', ['todo:read'], Lifetime::D30);
    $held2 = $svc->create($a, 'h2', ['todo:read'], Lifetime::D30);
    $old = $svc->create($a, 'old', ['todo:read'], Lifetime::D30);
    $svc->revoke($a, $old->grant);
    $created = $svc->create($a, 'for p', ['todo:read'], Lifetime::D30, $p);
    $others = $svc->create($b, 'by b', ['todo:read'], Lifetime::D30, $p);

    return compact('a', 'b', 'p', 'held1', 'held2', 'old', 'created', 'others');
}

test('demoting an admin revokes held and created tokens, audits once and the next call is 401', function () {
    ['a' => $a, 'p' => $p, 'held1' => $h1, 'held2' => $h2, 'created' => $c, 'others' => $o, 'old' => $old] = demoSetup();
    $oldRevokedAt = $old->grant->fresh()->revoked_at;

    $a->forceFill(['is_admin' => false])->save();

    foreach ([$h1, $h2, $c] as $t) {
        $g = $t->grant->fresh();
        expect($g->revoked_at)->not->toBeNull();
        expect(Token::find($g->token_id)->revoked)->toBeTrue();
        $this->getJson('/api/v1/me', demoBearer($t))->assertUnauthorized();
    }
    expect($o->grant->fresh()->revoked_at)->toBeNull();
    $this->getJson('/api/v1/me', demoBearer($o))->assertOk();
    expect($old->grant->fresh()->revoked_at->equalTo($oldRevokedAt))->toBeTrue();
    $rows = AuditEntry::where('event', 'api_tokens_revoked_on_demotion')->get();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->target_user_id)->toBe($a->id)
        ->and($rows[0]->meta)->toEqual(['holder' => $a->id, 'count' => 3, 'created' => 1]);
});

test('with a signed-in admin the actor is that admin, in the console it is null', function () {
    ['a' => $a, 'b' => $b, 'held1' => $h1] = demoSetup();

    $this->actingAs($b);
    $a->forceFill(['is_admin' => false])->save();
    expect($h1->grant->fresh()->revoked_by_id)->toBe($b->id)
        ->and(AuditEntry::where('event', 'api_tokens_revoked_on_demotion')->first()->actor_id)->toBe($b->id);

    app('auth')->forgetGuards();
    auth()->logout();
    ['a' => $a2, 'held1' => $h2] = demoSetup();
    $a2->forceFill(['is_admin' => false])->save();
    $g = $h2->grant->fresh();
    expect($g->revoked_at)->not->toBeNull()->and($g->revoked_by_id)->toBeNull()
        ->and(AuditEntry::where('event', 'api_tokens_revoked_on_demotion')->latest('id')->first()->actor_id)->toBeNull();
});

test('promotion, unrelated saves and demoting a user without tokens write nothing', function () {
    $svc = app(ApiTokenService::class);
    $member = User::factory()->create();
    $a = User::factory()->admin()->create();
    $t = $svc->create($a, 'x', ['todo:read'], Lifetime::D30);

    $member->forceFill(['is_admin' => true])->save();
    $a->forceFill(['name' => 'Renamed'])->save();
    $member->forceFill(['is_admin' => false])->save();

    expect(AuditEntry::where('event', 'api_tokens_revoked_on_demotion')->count())->toBe(0)
        ->and($t->grant->fresh()->revoked_at)->toBeNull();
});

test('a rolled back demotion leaves the tokens active', function () {
    ['a' => $a, 'held1' => $h1] = demoSetup();

    try {
        DB::transaction(function () use ($a) {
            $a->forceFill(['is_admin' => false])->save();
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect($h1->grant->fresh()->revoked_at)->toBeNull()
        ->and(AuditEntry::where('event', 'api_tokens_revoked_on_demotion')->count())->toBe(0)
        ->and(ApiGrant::whereNull('revoked_at')->count())->toBeGreaterThan(0);
});
