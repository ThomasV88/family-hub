<?php

use App\Access\AccessLevel;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\CapabilityRegistry;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Medical\Queries\AiRunQuery;
use App\Medical\Viewer;
use App\Models\AuditEntry;
use App\Models\MedicalAiExtraction;
use App\Models\MedicalDocument;
use App\Models\MedicalSubject;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ApiActor;
use Tests\Support\FailingAuditLogger;
use Tests\Support\HealthDocApi;
use Tests\Support\MedicalFixtures;
use Tests\Support\RecipeImportFixtures as F;

// The Health AI notice acknowledged through a token (plan 17-30). No AI CLI is ever started: the job bus is faked.

function hnapiNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

/** @return array{0: User, 1: MedicalSubject} a member with Edit and a person whose AI setting is on; the notice is NOT acknowledged */
function hnapiSetup(bool $consent = true, bool $ocr = true): array
{
    Storage::fake('medical');
    Bus::fake();
    F::enableCodex();
    config(['ai.ocr.enabled' => $ocr]);
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, AccessLevel::Edit);
    $person = MedicalFixtures::subject(['name' => 'Notice Person', 'ai_consent' => $consent], [[$user, AccessLevel::Edit]]);

    return [$user, $person];
}

/** The three capabilities: [url, a check that the action happened, a check that it did not]. */
function hnapiTargets(User $user, MedicalSubject $person): array
{
    $doc = HealthDocApi::pdf($person);
    $batch = (string) Str::uuid();
    DB::table('medical_upload_batches')->insert([
        'id' => $batch, 'subject_id' => $person->id, 'created_by' => $user->id, 'acted_by' => $user->id,
        'status' => 'open', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $bdoc = MedicalDocument::factory()->pdf()->create(['subject_id' => $person->id, 'upload_batch_id' => $batch]);
    $item = (string) Str::uuid();
    DB::table('medical_upload_batch_items')->insert([
        'id' => $item, 'batch_id' => $batch, 'document_id' => $bdoc->getKey(), 'position' => 1, 'state' => 'sent',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // The create target needs no open batch of its own: it uses a second person.
    $second = MedicalFixtures::subject(['name' => 'Second Person', 'ai_consent' => (bool) $person->ai_consent], [[$user, AccessLevel::Edit]]);

    return [
        'run' => ["/api/v1/health/people/{$person->id}/documents/{$doc->id}/ai", $person->id, fn () => MedicalAiExtraction::count() === 1],
        'batch' => ["/api/v1/health/people/{$second->id}/upload-batches", $second->id, fn () => DB::table('medical_upload_batches')->where('subject_id', $second->id)->count() === 1],
        'rescan' => ["/api/v1/health/people/{$person->id}/upload-batches/$batch/items/$item/rescan", $person->id, fn () => DB::table('medical_upload_batch_items')->where('id', $item)->value('rescan_count') === 1],
    ];
}

function hnapiAcks(): int
{
    return DB::table('ai_notice_acks')->count();
}

function hnapiRows(string $kind): int
{
    return AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->where('meta->kind', $kind)->count();
}

$scopes = ['health:write', 'health:documents'];

foreach (['run', 'batch', 'rescan'] as $which) {
    test("[$which] without the flag the answer is 409 notice_required with the providers and the text flag, nothing is stored", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup();
        [$url, , $happened] = hnapiTargets($user, $person)[$which];

        $r = $this->postJson($url, [], ApiActor::headers($user, $scopes))->assertStatus(409);
        expect($r->json('error.errors'))->toBe(['notice_required'])
            ->and($r->json('error.details'))->toBe(['providers' => app(AiRunQuery::class)->providers(), 'text_notice' => true])
            ->and($happened())->toBeFalse()->and(hnapiAcks())->toBe(0)->and(hnapiRows('health_ai_notice'))->toBe(0);
    });

    test("[$which] acknowledged with the shown providers stores the acknowledgement and writes both consent rows (subject = person)", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup();
        [$url, $subject, $happened] = hnapiTargets($user, $person)[$which];
        $providers = app(AiRunQuery::class)->providers();

        $this->postJson($url, ['acknowledged' => true, 'providers' => $providers, 'text_notice' => true], ApiActor::headers($user, $scopes))->assertSuccessful();

        $ack = DB::table('ai_notice_acks')->where('user_id', $user->id)->first();
        expect($happened())->toBeTrue()->and($ack->providers)->toBe(implode(',', collect($providers)->sort()->all()))->and($ack->text_notice_acked_at)->not->toBeNull()
            ->and(hnapiRows('health_ai_notice'))->toBe(1)->and(hnapiRows('health_ocr_notice'))->toBe(1);
        foreach (['health_ai_notice', 'health_ocr_notice'] as $kind) {
            $row = AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->where('meta->kind', $kind)->sole();
            expect($row->actor_id)->toBe($user->id)->and($row->meta['subject'])->toBe($subject)->and($row->meta['value'])->toBe('ack')->and($row->meta['via'])->toBe('rest');
            // Only ids and flags: no provider names, no document titles.
            expect(json_encode($row->meta))->not->toContain('codex')->not->toContain('copilot')->not->toContain('Blood test');
        }
    });

    test("[$which] a stale provider set is refused: nothing stored, no consent row", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup();
        [$url, , $happened] = hnapiTargets($user, $person)[$which];

        $r = $this->postJson($url, ['acknowledged' => true, 'providers' => ['copilot'], 'text_notice' => true], ApiActor::headers($user, $scopes))->assertStatus(409);
        expect($r->json('error.errors'))->toBe(['notice_required'])->and($r->json('error.details.providers'))->toBe(app(AiRunQuery::class)->providers())
            ->and($happened())->toBeFalse()->and(hnapiAcks())->toBe(0)->and(AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->count())->toBe(0);
    });

    test("[$which] without the text statement while OCR is on is refused and stores nothing", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup();
        [$url, , $happened] = hnapiTargets($user, $person)[$which];

        $this->postJson($url, ['acknowledged' => true, 'providers' => app(AiRunQuery::class)->providers()], ApiActor::headers($user, $scopes))->assertStatus(409);
        expect($happened())->toBeFalse()->and(hnapiAcks())->toBe(0)->and(AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->count())->toBe(0);
    });

    test("[$which] with OCR off only the provider notice is audited and text_notice is false in the details", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup(ocr: false);
        [$url, , $happened] = hnapiTargets($user, $person)[$which];
        $providers = app(AiRunQuery::class)->providers();

        $r = $this->postJson($url, [], ApiActor::headers($user, $scopes))->assertStatus(409);
        expect($r->json('error.details.text_notice'))->toBeFalse();

        hnapiNext();
        $this->postJson($url, ['acknowledged' => true, 'providers' => $providers, 'text_notice' => true], ApiActor::headers($user, $scopes))->assertSuccessful();
        expect($happened())->toBeTrue()->and(hnapiRows('health_ai_notice'))->toBe(1)->and(hnapiRows('health_ocr_notice'))->toBe(0);
    });

    test("[$which] a person with the AI setting off stays refused with consent_off and the setting is not switched on", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup(consent: false);
        [$url, , $happened] = hnapiTargets($user, $person)[$which];

        $r = $this->postJson($url, ['acknowledged' => true, 'providers' => app(AiRunQuery::class)->providers(), 'text_notice' => true], ApiActor::headers($user, $scopes))->assertStatus(409);
        expect($r->json('error.errors'))->toBe(['consent_off'])->and($happened())->toBeFalse()->and(hnapiAcks())->toBe(0)
            ->and(AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->count())->toBe(0)
            ->and((bool) MedicalSubject::find($person->id)->ai_consent)->toBeFalse();
    });

    test("[$which] a failing audit write stores nothing (fail closed)", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup();
        [$url, , $happened] = hnapiTargets($user, $person)[$which];
        $providers = app(AiRunQuery::class)->providers();
        $this->app->instance(AuditLogger::class, new FailingAuditLogger);

        $this->postJson($url, ['acknowledged' => true, 'providers' => $providers, 'text_notice' => true], ApiActor::headers($user, $scopes))->assertStatus(500);
        expect($happened())->toBeFalse()->and(hnapiAcks())->toBe(0);
    });

    test("[$which] the sensitive kill switch refuses before anything is stored", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup();
        [$url, , $happened] = hnapiTargets($user, $person)[$which];
        app(ApiAccess::class)->set(User::factory()->admin()->create(), ApiAccessMode::SensitiveOff);

        $this->postJson($url, ['acknowledged' => true, 'providers' => app(AiRunQuery::class)->providers(), 'text_notice' => true], ApiActor::headers($user, $scopes))
            ->assertForbidden()->assertJsonPath('error.code', 'api_sensitive_disabled');
        expect($happened())->toBeFalse()->and(hnapiAcks())->toBe(0);
    });

    test("[$which] an already acknowledged member writes no consent row", function () use ($which, $scopes) {
        [$user, $person] = hnapiSetup();
        [$url, , $happened] = hnapiTargets($user, $person)[$which];
        $query = app(AiRunQuery::class);
        $query->recordAcknowledgment(Viewer::for($user), $query->providers());

        $this->postJson($url, ['acknowledged' => true, 'providers' => $query->providers(), 'text_notice' => true], ApiActor::headers($user, $scopes))->assertSuccessful();
        expect($happened())->toBeTrue()->and(AuditEntry::where('event', AuditEvent::ApiConsentRecorded->value)->count())->toBe(0);
    });
}

test('the three capabilities are described as sensitive consent actions with the prompt-injection warning', function () {
    foreach (['health_start_ai_run', 'health_create_upload_batch', 'health_rescan_batch_item'] as $name) {
        $cap = collect(app(CapabilityRegistry::class)->all())->firstWhere('name', $name);
        expect($cap->description)->toStartWith('SENSITIVE consent action:')->and($cap->description)->toContain('prompt-injection');
    }
});
