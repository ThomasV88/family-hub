<?php

use App\Access\AccessLevel;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\CapabilityRegistry;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ApiActor;
use Tests\Support\FailingAuditLogger;
use Tests\Support\MedicalFixtures;
use Tests\Support\RecipeImportFixtures as F;

function capiNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function capiHealthUser(AccessLevel $level = AccessLevel::Edit): User
{
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, $level);

    return $user;
}

function capiRecipeAck(User $user): ?string
{
    return DB::table('ai_notice_acks')->where('user_id', $user->id)->value('recipe_providers');
}

test('start import is refused with the provider set as details until the notice is acknowledged, then accepted', function () {
    Queue::fake();
    F::enableCodex();
    $user = F::member(null);
    $h = ApiActor::headers($user, ['recipes:write']);

    $this->postJson('/api/v1/recipes/imports', ['url' => F::PAGE_URL], $h)
        ->assertStatus(409)->assertJsonPath('error.errors.0', 'ai_notice_required')->assertJsonPath('error.details.providers', ['codex']);

    capiNext();
    $this->postJson('/api/v1/recipes/imports/notice', ['providers' => ['codex']], $h)->assertNoContent();
    expect(capiRecipeAck($user))->toBe('codex');

    capiNext();
    $this->postJson('/api/v1/recipes/imports', ['url' => F::PAGE_URL], $h)->assertStatus(202);
});

test('acknowledging the recipe notice writes one consent audit row with holder, token, creator, kind and module', function () {
    F::enableCodex();
    $user = F::member(null);

    $this->postJson('/api/v1/recipes/imports/notice', ['providers' => ['codex']], ApiActor::headers($user, ['recipes:write']))->assertNoContent();

    $rows = AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->get();
    $grant = ApiGrant::query()->firstOrFail();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->actor_id)->toBe($user->id)
        ->and($rows[0]->module)->toBe('recipes')
        ->and($rows[0]->meta)->toMatchArray(['via' => 'rest', 'token' => $grant->getKey(), 'kind' => 'recipes_ai_notice', 'value' => 'ack'])
        ->and($rows[0]->meta)->not->toHaveKey('subject');
    if ($grant->created_by_id !== null) {
        expect($rows[0]->meta['creator'])->toBe($grant->created_by_id);
    }
});

test('a stale provider set is 409 notice_changed with the current set, stores nothing and leaves no consent row', function () {
    Queue::fake();
    F::enableCodex();
    $user = F::member(null);
    $h = ApiActor::headers($user, ['recipes:write']);

    $this->postJson('/api/v1/recipes/imports/notice', ['providers' => ['copilot']], $h)
        ->assertStatus(409)->assertJsonPath('error.errors.0', 'notice_changed')->assertJsonPath('error.details.providers', ['codex']);

    expect(capiRecipeAck($user))->toBeNull()
        ->and(AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->count())->toBe(0);
    capiNext();
    $this->postJson('/api/v1/recipes/imports', ['url' => F::PAGE_URL], $h)->assertStatus(409)->assertJsonPath('error.errors.0', 'ai_notice_required');
});

test('recipe notice: a failing audit write stores nothing (fail closed) and a view-only member is refused', function () {
    F::enableCodex();
    $user = F::member(null);
    $h = ApiActor::headers($user, ['recipes:write']);
    $this->app->instance(AuditLogger::class, new FailingAuditLogger);

    $this->postJson('/api/v1/recipes/imports/notice', ['providers' => ['codex']], $h)->assertStatus(500);
    expect(capiRecipeAck($user))->toBeNull();

    $this->app->forgetInstance(AuditLogger::class);
    capiNext();
    $viewer = F::member(null, 'view');
    $this->postJson('/api/v1/recipes/imports/notice', ['providers' => ['codex']], ApiActor::headers($viewer, ['recipes:write']))->assertForbidden();
    expect(capiRecipeAck($viewer))->toBeNull();
});

test('health_set_ai_consent turns the setting on and off, with the web consent row and the API consent row', function () {
    $user = capiHealthUser();
    $person = MedicalFixtures::subject(['ai_consent' => false], [[$user, AccessLevel::Edit]]);
    $h = ApiActor::headers($user, ['health:read', 'health:write']);

    $this->patchJson("/api/v1/health/people/{$person->id}/ai-consent", ['value' => true], $h)
        ->assertOk()->assertJson(['person' => $person->id, 'ai_consent' => true]);
    expect((bool) $person->fresh()->ai_consent)->toBeTrue();

    $rows = AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->get();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->actor_id)->toBe($user->id)
        ->and($rows[0]->module)->toBe('health')
        ->and($rows[0]->meta)->toMatchArray(['via' => 'rest', 'kind' => 'health_ai_consent', 'subject' => $person->id, 'value' => 'on'])
        ->and(AuditEntry::where('event', AuditEvent::MedicalConsentChanged->value)->count())->toBe(1);

    capiNext();
    $this->patchJson("/api/v1/health/people/{$person->id}/ai-consent", ['value' => false], $h)->assertOk()->assertJson(['ai_consent' => false]);
    expect((bool) $person->fresh()->ai_consent)->toBeFalse()
        ->and(AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->orderBy('id')->get()->last()->meta['value'])->toBe('off');
});

test('health_set_ai_consent: hidden and unknown people are the same 404 with no consent row; view-only is 404 too; a bad value is 422', function () {
    $user = capiHealthUser();
    $other = capiHealthUser();
    $hidden = MedicalFixtures::subject(['ai_consent' => false], [[$other, AccessLevel::Edit]]);
    $viewOnly = MedicalFixtures::subject(['ai_consent' => false], [[$user, AccessLevel::View]]);
    $h = ApiActor::headers($user, ['health:write']);

    $a = $this->patchJson("/api/v1/health/people/{$hidden->id}/ai-consent", ['value' => true], $h)->assertNotFound();
    capiNext();
    $b = $this->patchJson('/api/v1/health/people/'.Str::uuid7().'/ai-consent', ['value' => true], $h)->assertNotFound();
    capiNext();
    $this->patchJson("/api/v1/health/people/{$viewOnly->id}/ai-consent", ['value' => true], $h)->assertNotFound();
    capiNext();
    $this->patchJson("/api/v1/health/people/{$viewOnly->id}/ai-consent", ['value' => 'maybe'], $h)->assertStatus(422);

    expect($a->json())->toEqual($b->json())
        ->and((bool) $hidden->fresh()->ai_consent)->toBeFalse()
        ->and((bool) $viewOnly->fresh()->ai_consent)->toBeFalse()
        ->and(AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->count())->toBe(0);
});

test('health_set_ai_consent: a holder with Health view only is 403', function () {
    $user = capiHealthUser(AccessLevel::View);
    $person = MedicalFixtures::subject(['ai_consent' => false], [[$user, AccessLevel::View]]);

    $this->patchJson("/api/v1/health/people/{$person->id}/ai-consent", ['value' => true], ApiActor::headers($user, ['health:write']))->assertForbidden();
    expect((bool) $person->fresh()->ai_consent)->toBeFalse()
        ->and(AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->count())->toBe(0);
});

test('health_set_ai_consent: a failing audit write leaves the setting unchanged (fail closed)', function () {
    $user = capiHealthUser();
    $person = MedicalFixtures::subject(['ai_consent' => false], [[$user, AccessLevel::Edit]]);
    $h = ApiActor::headers($user, ['health:write']);
    $this->app->instance(AuditLogger::class, new FailingAuditLogger);

    $this->patchJson("/api/v1/health/people/{$person->id}/ai-consent", ['value' => true], $h)->assertStatus(500);

    expect((bool) $person->fresh()->ai_consent)->toBeFalse();
});

test('the sensitive kill switch refuses health_set_ai_consent', function () {
    $user = capiHealthUser();
    $person = MedicalFixtures::subject(['ai_consent' => false], [[$user, AccessLevel::Edit]]);
    app(ApiAccess::class)->set(User::factory()->admin()->create(), ApiAccessMode::SensitiveOff);

    $this->patchJson("/api/v1/health/people/{$person->id}/ai-consent", ['value' => true], ApiActor::headers($user, ['health:write']))
        ->assertForbidden()->assertJsonPath('error.code', 'api_sensitive_disabled');
    expect((bool) $person->fresh()->ai_consent)->toBeFalse();
});

test('both capabilities are described as sensitive consent actions with the prompt-injection warning', function () {
    foreach (['recipes_acknowledge_import_notice', 'health_set_ai_consent'] as $name) {
        $cap = collect(app(CapabilityRegistry::class)->all())->firstWhere('name', $name);
        expect($cap->description)->toStartWith('SENSITIVE consent action:')->and($cap->description)->toContain('prompt-injection');
    }
});
