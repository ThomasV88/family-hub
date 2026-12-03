<?php

use App\Access\AccessLevel;
use App\Medical\Ai\RunExtractionJob;
use App\Models\AuditEntry;
use App\Models\MedicalAiExtraction;
use App\Models\MedicalVisit;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\HealthDocApi;
use Tests\Support\MedicalFixtures;

// AI extraction over the API. No CLI is ever started: a run is a queued row and the job bus is faked (HealthDocApi::acknowledge).

function haiapiSetup(bool $consent = true, bool $ack = true, AccessLevel $level = AccessLevel::Edit): array
{
    Storage::fake('medical');
    $user = hdapiUser($level);
    $person = MedicalFixtures::subject(['ai_consent' => $consent], [[$user, $level]]);
    $doc = HealthDocApi::pdf($person);
    if ($ack) {
        HealthDocApi::acknowledge($user);
    } else {
        Bus::fake();
    }

    return [$user, $person, $doc];
}

test('starting a run needs the person\'s consent and the in-app notice, then queues one run and audits ids only', function () {
    [$user, $person, $doc] = haiapiSetup(consent: false);
    $url = "/api/v1/health/people/{$person->id}/documents/{$doc->id}/ai";
    $scopes = ['health:write', 'health:documents'];

    $r = $this->postJson($url, [], hdapiHeaders($user, ['health:write']))->assertForbidden();
    expect($r->json('error.code'))->toBe('insufficient_scope');

    hdapiNext();
    $r = $this->postJson($url, ['acknowledged' => true], hdapiHeaders($user, $scopes))->assertStatus(409);
    expect($r->json('error.errors'))->toBe(['consent_off'])->and(MedicalAiExtraction::count())->toBe(0);

    DB::table('medical_subjects')->where('id', $person->id)->update(['ai_consent' => true]);
    DB::table('ai_notice_acks')->delete();
    hdapiNext();
    // The token cannot acknowledge the notice for the member, even when it sends the flag.
    $r = $this->postJson($url, ['acknowledged' => true, 'providers' => ['codex']], hdapiHeaders($user, $scopes))->assertStatus(409);
    expect($r->json('error.errors'))->toBe(['notice_required'])->and(MedicalAiExtraction::count())->toBe(0)->and(DB::table('ai_notice_acks')->count())->toBe(0);

    HealthDocApi::acknowledge($user);
    hdapiNext();
    $r = $this->postJson($url, [], hdapiHeaders($user, $scopes))->assertStatus(202);
    $run = MedicalAiExtraction::query()->sole();
    expect($r->json())->toBe(['status' => 'queued', 'extraction_id' => $run->id])->and($run->status)->toBe('queued')->and($run->started_by)->toBe($user->id);
    Bus::assertDispatched(RunExtractionJob::class, 1);

    $call = AuditEntry::where('event', 'api_call')->where('meta->capability', 'health_start_ai_run')->where('meta->outcome', 'allowed')->latest('id')->first();
    expect($call->meta['subject'])->toBe($person->id)->and($call->meta['document'])->toBe($doc->id);
    expect(AuditEntry::where('event', 'medical_ai_run_requested')->where('meta->document', $doc->id)->exists())->toBeTrue();

    hdapiNext();
    $again = $this->postJson($url, [], hdapiHeaders($user, $scopes))->assertStatus(409);
    expect($again->json('error.errors'))->toBe(['active']);
});

test('the 11th run start within an hour on one token is 429 and a second token is limited separately', function () {
    [$user, $person, $doc] = haiapiSetup();
    $url = "/api/v1/health/people/{$person->id}/documents/{$doc->id}/ai";
    $a = hdapiHeaders($user, ['health:write', 'health:documents']);
    $b = hdapiHeaders($user, ['health:write', 'health:documents']);

    $first = null;
    for ($i = 0; $i < 10; $i++) {
        hdapiNext();
        $status = $this->postJson($url, [], $a)->getStatusCode();
        $first ??= $status;
        expect($status)->toBeIn([202, 409]);
    }
    expect($first)->toBe(202);
    hdapiNext();
    $limited = $this->postJson($url, [], $a);
    expect($limited->status())->toBe(429)->and($limited->json('error.code'))->toBe('too_many_requests');

    hdapiNext();
    expect($this->postJson($url, [], $b)->getStatusCode())->not->toBe(429);
    expect(MedicalAiExtraction::count())->toBe(1);
});

test('status, review, accept, reject, undo and cancel follow the web rules', function () {
    [$user, $person, $doc] = haiapiSetup();
    $run = HealthDocApi::ready($doc);
    $base = "/api/v1/health/people/{$person->id}";
    $h = fn (array $s) => (hdapiNext() ?? true) ? hdapiHeaders($user, $s) : [];

    $status = $this->getJson("$base/ai-status", $h(['health:read']))->assertOk();
    expect($status->json('data.0.document_id'))->toBe($doc->id)->and($status->json('data.0.status'))->toBe('ready')->and($status->json('data.0.pending'))->toBe(2)
        ->and($status->json())->toHaveKey('available');

    $this->getJson("$base/documents/{$doc->id}/review", $h(['health:read']))->assertForbidden();
    $review = $this->getJson("$base/documents/{$doc->id}/review", $h(['health:read', 'health:documents']))->assertOk();
    expect($review->json('extraction.id'))->toBe($run->id)->and($review->json('extraction.sections.visits.0.key'))->toBe('visit-0')
        ->and($review->json('extraction.sections.visits.0.state'))->toBe('pending')->and($review->json('extraction.pending'))->toBe(2);

    $rejected = $this->postJson("$base/ai/{$run->id}/reject", ['entry' => 'medication-0'], $h(['health:write']))->assertOk();
    expect($rejected->json('state'))->toBe('rejected')->and($rejected->json('pending'))->toBe(1);
    $undone = $this->postJson("$base/ai/{$run->id}/undo", ['entry' => 'medication-0'], $h(['health:write']))->assertOk();
    expect($undone->json('state'))->toBe('pending');

    $accepted = $this->postJson("$base/ai/{$run->id}/accept", ['entry' => 'visit-0', 'values' => ['doctor' => 'Dr Edited']], $h(['health:write']))->assertOk();
    expect($accepted->json('state'))->toBe('accepted')->and($accepted->json('record_type'))->toBe('visit')->and($accepted->json('edited'))->toBeTrue();
    $visit = MedicalVisit::query()->findOrFail($accepted->json('record_id'));
    expect($visit->doctor)->toBe('Dr Edited')->and($visit->source)->toBe('ai')->and($visit->verified_at)->toBeNull();

    $this->postJson("$base/ai/{$run->id}/accept", [], $h(['health:write']))->assertStatus(422);
    $this->postJson("$base/ai/{$run->id}/accept", ['entry' => 'visit-9'], $h(['health:write']))->assertNotFound();

    $queued = MedicalAiExtraction::factory()->forDocument(HealthDocApi::pdf($person))->queued()->create();
    $cancel = $this->postJson("$base/ai/{$queued->id}/cancel", [], $h(['health:write']))->assertOk();
    expect($cancel->json('status'))->toBe('cancelled')->and(MedicalAiExtraction::query()->findOrFail($queued->id)->status)->toBe('cancelled');
});

test('a superseded proposal is a 409 and a document without a reviewable run is a 409 on review', function () {
    [$user, $person, $doc] = haiapiSetup();
    $old = MedicalAiExtraction::factory()->forDocument($doc)->superseded(HealthDocApi::proposal())->create();
    $base = "/api/v1/health/people/{$person->id}";

    $r = $this->postJson("$base/ai/{$old->id}/accept", ['entry' => 'visit-0'], hdapiHeaders($user, ['health:write']))->assertStatus(409);
    expect($r->json('error.errors'))->toBe(['superseded']);

    $plain = HealthDocApi::pdf($person);
    hdapiNext();
    $r = $this->getJson("$base/documents/{$plain->id}/review", hdapiHeaders($user, ['health:read', 'health:documents']))->assertStatus(409);
    expect($r->json('error.errors'))->toBe(['no_reviewable_run']);
});

test('hidden people, hidden documents and hidden runs are one 404 for every AI capability, and a view-only member cannot act', function () {
    [$user, $person, $doc] = haiapiSetup();
    $other = hdapiUser();
    $hiddenPerson = MedicalFixtures::subject(['ai_consent' => true], [[$other, AccessLevel::Edit]]);
    $hiddenDoc = HealthDocApi::pdf($hiddenPerson);
    $hiddenRun = HealthDocApi::ready($hiddenDoc, 'ZxHiddenAi');
    $unknown = (string) Str::uuid();
    $calls = fn (string $p, string $d, string $x) => [
        ['POST', "/api/v1/health/people/$p/documents/$d/ai", []], ['GET', "/api/v1/health/people/$p/documents/$d/review", []],
        ['POST', "/api/v1/health/people/$p/ai/$x/cancel", []], ['POST', "/api/v1/health/people/$p/ai/$x/accept", ['entry' => 'visit-0']],
        ['POST', "/api/v1/health/people/$p/ai/$x/reject", ['entry' => 'visit-0']], ['POST', "/api/v1/health/people/$p/ai/$x/undo", ['entry' => 'visit-0']],
        ['GET', "/api/v1/health/people/$p/ai-status", []],
    ];
    $headers = hdapiHeaders($user, ['health:read', 'health:write', 'health:documents', 'delete']);
    $send = function (array $call) use ($headers): string {
        hdapiNext();
        $r = $this->json($call[0], $call[1], $call[2], $headers);

        return $r->getStatusCode()."\n".preg_replace('#'.preg_quote($call[1], '#').'#', '', $r->getContent());
    };

    $hidden = $calls($hiddenPerson->id, $hiddenDoc->id, $hiddenRun->id);
    $random = $calls($unknown, $unknown, $unknown);
    foreach ($hidden as $i => $call) {
        expect($send($call))->toStartWith("404\n")->toBe($send($random[$i]), $call[1]);
    }
    // A visible person with a hidden document or run: start, review, cancel, accept, reject, undo are all the same 404.
    $mixed = $calls($person->id, $hiddenDoc->id, $hiddenRun->id);
    foreach ([0, 1, 2, 3, 4, 5] as $i) {
        expect($send($mixed[$i]))->toStartWith("404\n");
    }
    expect(MedicalAiExtraction::query()->whereKey($hiddenRun->id)->value('status'))->toBe('ready')->and(DB::table('medical_ai_decisions')->count())->toBe(0);

    [$viewer, $viewPerson, $viewDoc] = haiapiSetup(level: AccessLevel::View);
    $run = HealthDocApi::ready($viewDoc);
    $vh = hdapiHeaders($viewer, ['health:read', 'health:write', 'health:documents']);
    foreach ([['POST', "/api/v1/health/people/{$viewPerson->id}/documents/{$viewDoc->id}/ai"], ['POST', "/api/v1/health/people/{$viewPerson->id}/ai/{$run->id}/reject"]] as [$m, $url]) {
        hdapiNext();
        $this->json($m, $url, ['entry' => 'visit-0'], $vh)->assertStatus(403);
    }
    // The review is a View-level capability whose handler needs Edit on the person, like the web: a plain 404.
    hdapiNext();
    $this->getJson("/api/v1/health/people/{$viewPerson->id}/documents/{$viewDoc->id}/review", $vh)->assertNotFound();
    expect(DB::table('medical_ai_decisions')->count())->toBe(0);
});
