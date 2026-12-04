<?php

use App\Api\CapabilityRegistry;
use App\Models\MedicalSubject;
use App\Models\MedicalVisit;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApiActor;
use Tests\Support\MedicalApiPrivacy;
use Tests\Support\MedicalApiPrivacyBatches;
use Tests\Support\MedicalApiPrivacyDocuments;
use Tests\Support\MedicalPrivacy;

/*
 * The medical leak net (MedicalPrivacy, MedicalLeakSuiteTest, MedicalWriteParityTest) replayed with real bearer tokens:
 * hidden people and their records never show in an API read, a hidden id is the same 404 as a random one on every
 * Health capability that takes an id, and every SELECT and write carries the membership scope.
 */

MedicalApiPrivacyDocuments::register();
MedicalApiPrivacyBatches::register();

/** @return array<string, mixed> */
function hlApiScenario(): array
{
    $ctx = MedicalPrivacy::scenario();
    MedicalPrivacy::seedVisible($ctx);
    MedicalPrivacy::seedHidden($ctx);

    return $ctx;
}

it('picks up every read capability of the registry and fails when there are none', function () {
    $reads = MedicalApiPrivacy::readCapabilities();
    $registry = collect(app(CapabilityRegistry::class)->all())->filter(fn ($c) => $c->module?->value === 'health' && $c->readOnly)->pluck('name')->all();

    expect($reads)->not->toBeEmpty()->and($reads)->toEqualCanonicalizing($registry)
        ->and($reads)->toContain('health_list_people', 'health_get_person', 'health_get_emergency_card')
        ->and(MedicalApiPrivacy::idCapabilities())->not->toBeEmpty();
});

it('shows nothing of the hidden people in any API read: no canary, no hidden id, identical before and after the hidden data exists', function () {
    $ctx = MedicalPrivacy::scenario();
    MedicalPrivacy::seedVisible($ctx);

    $before = MedicalApiPrivacy::capture($this, $ctx['viewer'], $ctx, MedicalApiPrivacy::ALL_SCOPES);
    MedicalPrivacy::seedHidden($ctx);
    $after = MedicalApiPrivacy::capture($this, $ctx['viewer'], $ctx, MedicalApiPrivacy::ALL_SCOPES);

    expect($after)->not->toBeEmpty()->and($after)->toEqual($before);
    $hiddenIds = array_values(array_map('strval', array_filter($ctx['hidden'], fn ($v) => ! is_array($v))));
    foreach ($after as $key => $body) {
        // The seeded visible PDF is a stub poppler cannot render and the preview needs an image: those two answer 404 here
        // (the content proof is HealthDocumentsApiTest); everything else must answer 200.
        $renders = str_contains($key, '/preview') || str_contains($key, '/pages/');
        expect(str_starts_with($body, "200\n") || ($renders && str_starts_with($body, "404\n")))->toBeTrue("$key did not answer 200");
        $text = MedicalPrivacy::scannable($body);
        foreach ([...MedicalPrivacy::CANARY_NEEDLES, ...$hiddenIds] as $needle) {
            expect(str_contains($text, (string) $needle))->toBeFalse("'$needle' in $key");
        }
    }
    // Sanity: the visible data really is in the answers.
    $person = $ctx['person']->getKey();
    expect($after['api /api/v1/health/people'])->toContain('Visible Person')
        ->and($after["api /api/v1/health/people/{$person}"])->toContain('Dr Visible');
});

it('answers a hidden id and a random id identically with 404 on every Health capability that takes an id', function () {
    $ctx = hlApiScenario();

    $probe = MedicalApiPrivacy::hiddenIdProbe($this, $ctx['viewer'], $ctx);

    expect($probe)->not->toBeEmpty();
    foreach ($probe as $p) {
        expect($p['hidden'])->toBe($p['random'], "hidden vs random differ: {$p['label']}")->and($p['hidden'])->toStartWith("404\n", $p['label']);
    }
    $labels = array_column($probe, 'label');
    foreach (MedicalApiPrivacy::idCapabilities() as $name) {
        expect(count(array_filter($labels, fn ($l) => str_starts_with($l, $name.' '))))->toBeGreaterThan(0, "$name was not probed");
    }
    // The hidden records are untouched.
    expect(DB::table('medical_visits')->where('id', $ctx['hidden']['visit'])->value('notes'))->toBe(MedicalPrivacy::CANARY.' hidden notes')
        ->and(MedicalSubject::query()->whereKey($ctx['hidden']['person'])->value('archived_at'))->toBeNull()
        ->and(MedicalSubject::query()->whereKey($ctx['hidden']['archived_person'])->value('archived_at'))->not->toBeNull();
});

it('issues only membership-scoped SELECTs from every health read capability', function () {
    $ctx = hlApiScenario();

    $statements = [];
    DB::listen(function ($query) use (&$statements) {
        $statements[] = $query->sql;
    });
    $captured = MedicalApiPrivacy::capture($this, $ctx['viewer'], $ctx, MedicalApiPrivacy::ALL_SCOPES);

    $medical = array_filter($statements, fn (string $s) => preg_match('/\bmedical_(subjects|visits|allergies|medications|vaccinations|contacts)\b/', $s) === 1);
    expect($captured)->not->toBeEmpty()->and($medical)->not->toBeEmpty()
        ->and(MedicalPrivacy::unscopedReads($statements))->toBe([]);
});

it('issues only membership-scoped mutations from the health write capabilities', function () {
    $ctx = hlApiScenario();
    $viewer = $ctx['viewer'];
    $p = $ctx['person']->getKey();
    $base = '/api/v1/health/people';
    $visit = ['visited_on' => '2026-01-10', 'specialty_key' => 'cardiology', 'doctor' => 'Parity'];
    $oldVisit = MedicalVisit::factory()->create(['subject_id' => $p, 'created_at' => now()->subDays(30)]);
    $requests = [
        ['POST', $base, ['name' => 'Parity Person']],
        ['PATCH', "$base/$p", ['name' => 'Parity Person', 'contacts' => [['name' => 'C', 'phone' => '123 456']]]],
        ['POST', "$base/$p/visits", $visit],
        ['PATCH', "$base/$p/visits/{$ctx['visit']}", $visit],
        ['POST', "$base/$p/visits/{$ctx['visit']}/verify", []],
        ['DELETE', "$base/$p/visits/{$oldVisit->id}", []],
        ['POST', "$base/$p/archive/{$oldVisit->id}/restore", ['type' => 'visit']],
        ['POST', "$base/$p/allergies", ['substance' => 'X', 'severity' => 'mild']],
        ['PATCH', "$base/$p/allergies/{$ctx['allergy']}", ['substance' => 'Y', 'severity' => 'mild']],
        ['POST', "$base/$p/allergies/{$ctx['allergy']}/verify", []],
        ['DELETE', "$base/$p/allergies/{$ctx['allergy']}", []],
        ['POST', "$base/$p/medications", ['name' => 'X']],
        ['PATCH', "$base/$p/medications/{$ctx['medication']}", ['name' => 'Y']],
        ['POST', "$base/$p/medications/{$ctx['medication']}/verify", []],
        ['DELETE', "$base/$p/medications/{$ctx['medication']}", []],
        ['POST', "$base/$p/vaccinations", ['vaccine' => 'X', 'given_on' => '2026-01-01']],
        ['PATCH', "$base/$p/vaccinations/{$ctx['vaccination']}", ['vaccine' => 'Y', 'given_on' => '2026-01-01']],
        ['POST', "$base/$p/vaccinations/{$ctx['vaccination']}/given", ['given_on' => '2026-01-02']],
        ['POST', "$base/$p/vaccinations/{$ctx['vaccination']}/verify", []],
        ['DELETE', "$base/$p/vaccinations/{$ctx['vaccination']}", []],
        ['DELETE', "$base/$p", []],
        ['POST', "$base/$p/restore", []],
    ];
    $exempt = ['health_create_person' => ['/^insert into "?medical_subjects"?\b/', '/^insert into "?medical_subject_members"?\b/']];

    foreach ($requests as [$method, $url, $payload]) {
        MedicalPrivacy::assertScopedMutations(function () use ($method, $url, $payload, $viewer) {
            MedicalApiPrivacy::fresh();
            $this->json($method, $url, $payload, ApiActor::headers($viewer, MedicalApiPrivacy::ALL_SCOPES));
        }, $url === $base ? $exempt['health_create_person'] : []);
    }
    expect(count($requests))->toBe(22);
});
