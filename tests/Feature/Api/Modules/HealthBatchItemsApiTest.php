<?php

use App\Access\AccessLevel;
use App\Access\Preset;
use App\Api\CapabilityRegistry;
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
use Tests\Support\HealthDocApi;
use Tests\Support\MedicalFixtures;

// Upload batch item review over the API (plan 17-34). No AI CLI is ever started: the job bus is faked.

const HBIAPI_SCOPES = ['health:read', 'health:write', 'health:documents', 'delete'];

function hbiapiNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

/** @return array{0: User, 1: MedicalSubject, 2: string, 3: string} member, person, batch id, item id (with a ready visit proposal) */
function hbiapiSetup(bool $ack = true, AccessLevel $level = AccessLevel::Edit): array
{
    Storage::fake('medical');
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, $level);
    $person = MedicalFixtures::subject(['name' => 'Item Person', 'ai_consent' => true], [[$user, $level]]);
    if ($ack) {
        HealthDocApi::acknowledge($user);
    } else {
        Bus::fake();
    }
    [$batch, $item] = hbiapiItem($person->id, $user->id);

    return [$user, $person, $batch, $item];
}

/** @return array{0: string, 1: string} */
function hbiapiItem(string $subject, int $userId): array
{
    $batch = (string) Str::uuid();
    DB::table('medical_upload_batches')->insert([
        'id' => $batch, 'subject_id' => $subject, 'created_by' => $userId, 'acted_by' => $userId,
        'status' => 'open', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $document = MedicalDocument::factory()->pdf()->create(['subject_id' => $subject, 'upload_batch_id' => $batch]);
    $payload = [
        'schema_version' => 1, 'document_date' => null, 'specialty_key' => null,
        'visits' => [['visited_on' => '2026-01-05', 'doctor' => null, 'specialty_key' => 'general_practice', 'specialty_other' => null, 'diagnosis' => null, 'notes' => null]],
        'medications' => [], 'allergies' => [], 'vaccinations' => [],
    ];
    $extraction = MedicalAiExtraction::factory()->forDocument($document)->ready($payload, 1)->create(['started_by' => $userId]);
    DB::table('medical_ai_extractions')->where('id', $extraction->getKey())->update(['upload_batch_id' => $batch]);
    $item = (string) Str::uuid();
    DB::table('medical_upload_batch_items')->insert([
        'id' => $item, 'batch_id' => $batch, 'document_id' => $document->getKey(), 'position' => 1, 'state' => 'sent',
        'extraction_id' => $extraction->getKey(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$batch, $item];
}

test('an item is reviewed like in the web wizard: cursor, choices, adjustments, continue, and removal needs the delete grant', function () {
    [$user, $person, $batch, $item] = hbiapiSetup();
    $base = "/api/v1/health/people/{$person->id}/upload-batches/$batch";
    $h = fn (array $s = HBIAPI_SCOPES) => ApiActor::headers($user, $s);

    $this->putJson("$base/current", ['item_id' => $item], $h())->assertNoContent();
    expect(DB::table('medical_upload_batches')->where('id', $batch)->value('current_item_id'))->toBe($item);

    hbiapiNext();
    $this->putJson("$base/current", ['item_id' => (string) Str::uuid()], $h())->assertNotFound();

    hbiapiNext();
    $c = $this->putJson("$base/items/$item/choices", ['choices' => ['visit-0' => ['decision' => 'reject']]], $h())->assertOk();
    expect($c->json('choices.visit-0.decision'))->toBe('reject');

    hbiapiNext();
    $this->putJson("$base/items/$item/choices", ['choices' => ['visit-0' => ['decision' => 'maybe']]], $h())->assertStatus(422);
    hbiapiNext();
    $this->putJson("$base/items/$item/choices", [], $h())->assertStatus(422);

    hbiapiNext();
    $a = $this->putJson("$base/items/$item/adjustments", ['brightness' => 120, 'contrast' => 90, 'bw' => true], $h())->assertOk();
    expect($a->json('adjustments'))->toBe(['brightness' => 120, 'contrast' => 90, 'bw' => true]);
    hbiapiNext();
    $this->putJson("$base/items/$item/adjustments", ['brightness' => 500, 'contrast' => 90, 'bw' => true], $h())->assertStatus(422);

    hbiapiNext();
    $done = $this->postJson("$base/items/$item/continue", [], $h())->assertOk();
    expect($done->json())->toBe(['result' => 'finished', 'next_item_id' => null, 'approved' => 0, 'rejected' => 1]);

    [$batch2, $item2] = hbiapiItem($person->id, $user->id);
    DB::table('medical_upload_batches')->where('id', $batch)->update(['status' => 'finished']);
    $url = "/api/v1/health/people/{$person->id}/upload-batches/$batch2/items/$item2";
    hbiapiNext();
    $this->deleteJson($url, [], $h(['health:write', 'health:documents']))->assertForbidden();
    expect(DB::table('medical_upload_batch_items')->where('id', $item2)->exists())->toBeTrue();
    hbiapiNext();
    $this->deleteJson($url, [], $h())->assertNoContent();
    expect(DB::table('medical_upload_batch_items')->where('id', $item2)->exists())->toBeFalse();

    $call = AuditEntry::where('event', 'api_call')->where('meta->capability', 'health_remove_batch_item')->where('meta->outcome', 'allowed')->latest('id')->first();
    expect($call->meta['subject'])->toBe($person->id)->and($call->meta['record'])->toBe($batch2);
});

test('a rescan needs the in-app notice, and an acknowledged member starts it and the batch is kicked', function () {
    [$user, $person, $batch, $item] = hbiapiSetup(ack: false);
    $url = "/api/v1/health/people/{$person->id}/upload-batches/$batch/items/$item/rescan";
    $h = fn () => ApiActor::headers($user, ['health:write', 'health:documents']);

    $r = $this->postJson($url, ['acknowledged' => true, 'providers' => ['codex']], $h())->assertStatus(409);
    expect($r->json('error.errors'))->toBe(['notice_required'])
        ->and(DB::table('medical_upload_batch_items')->where('id', $item)->value('rescan_count'))->toBe(0)
        ->and(DB::table('ai_notice_acks')->count())->toBe(0);

    $query = app(AiRunQuery::class);
    $query->recordAcknowledgment(Viewer::for($user), $query->providers());
    hbiapiNext();
    $ok = $this->postJson($url, [], $h())->assertStatus(202);
    expect($ok->json())->toBe(['status' => 'queued'])
        ->and(DB::table('medical_upload_batch_items')->where('id', $item)->value('rescan_count'))->toBe(1);
});

test('a hidden person, another person\'s batch and an unknown batch or item are the same 404 on all six capabilities', function () {
    [$user, $person, $batch, $item] = hbiapiSetup();
    $other = MedicalSubject::factory()->create(['name' => 'Hidden Person']);
    [$theirBatch, $theirItem] = hbiapiItem($other->id, $user->id);
    $h = fn () => ApiActor::headers($user, HBIAPI_SCOPES);
    $call = function (string $method, string $url, array $body) use ($h) {
        hbiapiNext();
        $r = $this->json($method, $url, $body, $h());

        return [$r->getStatusCode(), preg_replace('/"request_id":"[^"]*"/', '', $r->getContent())];
    };
    $specs = [
        ['PUT', '/current', fn ($i) => ['item_id' => $i]],
        ['PUT', '/items/{i}/choices', fn ($i) => ['choices' => []]],
        ['PUT', '/items/{i}/adjustments', fn ($i) => ['brightness' => 100, 'contrast' => 100, 'bw' => false]],
        ['POST', '/items/{i}/rescan', fn ($i) => []],
        ['POST', '/items/{i}/continue', fn ($i) => []],
        ['DELETE', '/items/{i}', fn ($i) => []],
    ];
    $unknown = (string) Str::uuid();
    $unknownItem = (string) Str::uuid();
    foreach ($specs as [$method, $suffix, $body]) {
        $url = fn (string $p, string $b, string $i) => "/api/v1/health/people/$p/upload-batches/$b".str_replace('{i}', $i, $suffix);
        $a = $call($method, $url($person->id, $unknown, $unknownItem), $body($unknownItem));
        $variants = [
            $call($method, $url($person->id, $batch, $unknownItem), $body($unknownItem)),
            $call($method, $url($person->id, $theirBatch, $theirItem), $body($theirItem)),
            $call($method, $url($other->id, $theirBatch, $theirItem), $body($theirItem)),
            $call($method, $url($person->id, $batch, $theirItem), $body($theirItem)),
            $call($method, $url($other->id, $unknown, $unknownItem), $body($unknownItem)),
        ];
        expect($a[0])->toBe(404);
        foreach ($variants as $v) {
            expect($v)->toBe($a);
        }
    }
    expect(DB::table('medical_upload_batch_items')->count())->toBe(2);
});

test('a view-only member cannot change an item and the capabilities use the right throttles and grants', function () {
    [$user, $person, $batch, $item] = hbiapiSetup(level: AccessLevel::View);
    $this->putJson("/api/v1/health/people/{$person->id}/upload-batches/$batch/items/$item/adjustments", ['brightness' => 100, 'contrast' => 100, 'bw' => false], ApiActor::headers($user, HBIAPI_SCOPES))->assertForbidden();

    $caps = collect(app(CapabilityRegistry::class)->all())->keyBy('name');
    expect($caps['health_rescan_batch_item']->throttle)->toBe('ai')
        ->and($caps['health_continue_batch_item']->throttle)->toBe('ai')
        ->and($caps['health_set_batch_current']->throttle)->toBe('sensitive')
        ->and($caps['health_set_batch_choices']->throttle)->toBe('sensitive')
        ->and($caps['health_set_batch_adjustments']->throttle)->toBe('sensitive')
        ->and($caps['health_remove_batch_item']->throttle)->toBe('sensitive')
        ->and($caps['health_remove_batch_item']->destructive)->toBeTrue()
        ->and($caps['health_rescan_batch_item']->covers)->toBe(['health.batches.rescan'])
        ->and($caps['health_remove_batch_item']->covers)->toBe(['health.batches.items.destroy']);
});

test('the 11th rescan within an hour on one token is 429', function () {
    [$user, $person, $batch, $item] = hbiapiSetup();
    $url = "/api/v1/health/people/{$person->id}/upload-batches/$batch/items/$item/rescan";
    $h = ApiActor::headers($user, HBIAPI_SCOPES);

    for ($i = 0; $i < 10; $i++) {
        hbiapiNext();
        expect($this->postJson($url, [], $h)->getStatusCode())->not->toBe(429);
    }
    hbiapiNext();
    $this->postJson($url, [], $h)->assertStatus(429);
});
