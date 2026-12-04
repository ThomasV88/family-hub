<?php

use App\Access\AccessLevel;
use App\Access\Preset;
use App\Api\CapabilityRegistry;
use App\Models\AuditEntry;
use App\Models\MedicalDocument;
use App\Models\MedicalSubject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ApiActor;
use Tests\Support\HealthDocApi;
use Tests\Support\ImageFixtures;
use Tests\Support\MedicalFileFixtures;
use Tests\Support\MedicalFixtures;

// Upload batches over the API (plan 17-27). No AI CLI is ever started: the job bus is faked.

function hbapiUser(AccessLevel $level = AccessLevel::Edit): User
{
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, $level);

    return $user;
}

/** @param  list<string>  $scopes */
function hbapiHeaders(User $u, array $scopes): array
{
    return ApiActor::headers($u, $scopes);
}

function hbapiNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

const HBAPI_SCOPES = ['health:read', 'health:write', 'health:documents', 'delete'];

/** @return array{0: User, 1: MedicalSubject} a member with Edit, a person with AI consent and the notice acknowledged */
function hbapiSetup(bool $consent = true, bool $ack = true): array
{
    Storage::fake('medical');
    $user = hbapiUser();
    $person = MedicalFixtures::subject(['name' => 'Batch Person', 'ai_consent' => $consent], [[$user, AccessLevel::Edit]]);
    if ($ack) {
        HealthDocApi::acknowledge($user);
    } else {
        Bus::fake();
    }

    return [$user, $person];
}

test('a batch is created, filled with uploads, read, polled and deleted through the same pipeline as the web', function () {
    [$user, $person] = hbapiSetup();
    $base = "/api/v1/health/people/{$person->id}";
    $h = fn (array $s = HBAPI_SCOPES) => hbapiHeaders($user, $s);

    $created = $this->postJson("$base/upload-batches", [], $h())->assertCreated();
    $batch = $created->json('batch_id');
    expect($created->json())->toBe(['batch_id' => $batch])->and(Str::isUuid($batch))->toBeTrue();

    hbapiNext();
    // The capability has one fixed success status, so the open batch also answers 201 (existing: true tells them apart).
    $again = $this->postJson("$base/upload-batches", [], $h())->assertCreated();
    expect($again->json())->toBe(['batch_id' => $batch, 'existing' => true]);

    hbapiNext();
    $one = $this->post("$base/documents", ['file' => UploadedFile::fake()->createWithContent('a.pdf', MedicalFileFixtures::pdf()), 'upload_batch_id' => $batch], $h())->assertCreated();
    expect($one->json())->toHaveKeys(['id', 'kind', 'title'])->and($one->getContent())->not->toContain('path')->not->toContain('sha256');

    hbapiNext();
    $this->post("$base/documents", ['file' => UploadedFile::fake()->createWithContent('b.jpg', ImageFixtures::jpeg()), 'upload_batch_id' => $batch], $h())->assertCreated();

    // The pending documents are not in the person's document list yet.
    hbapiNext();
    expect($this->getJson("$base/documents", $h())->json('data'))->toBe([]);

    hbapiNext();
    $show = $this->getJson("$base/upload-batches/$batch", $h())->assertOk();
    expect($show->json('batch.id'))->toBe($batch)->and($show->json('batch.counts.total'))->toBe(2)
        ->and($show->json('items'))->toHaveCount(2)
        ->and($show->json('items.0'))->toHaveKeys(['id', 'document_id', 'title', 'kind', 'state', 'position'])
        ->and($show->json('limits'))->toHaveKeys(['max_files', 'max_mb', 'max_rescans'])
        ->and($show->getContent())->not->toContain('path')->not->toContain('sha256');

    hbapiNext();
    $status = $this->getJson("$base/upload-batches/$batch/status", $h())->assertOk();
    expect($status->json('batch.counts.total'))->toBe(2)->and($status->json('items'))->toHaveCount(2);

    $call = AuditEntry::where('event', 'api_call')->where('meta->capability', 'health_get_upload_batch')->where('meta->outcome', 'allowed')->latest('id')->first();
    expect($call->meta['subject'])->toBe($person->id)->and($call->meta['record'])->toBe($batch);

    hbapiNext();
    $this->deleteJson("$base/upload-batches/$batch", [], $h(['health:write', 'health:documents']))->assertForbidden();
    expect(DB::table('medical_upload_batches')->count())->toBe(1);

    hbapiNext();
    $gone = $this->deleteJson("$base/upload-batches/$batch", [], $h())->assertOk();
    expect($gone->json('removed'))->toBe(2)->and(DB::table('medical_upload_batches')->count())->toBe(0)->and(MedicalDocument::count())->toBe(0);
});

test('a closed, unknown or foreign batch is refused for an upload, and a duplicate file too, without writing a file', function () {
    [$user, $person] = hbapiSetup();
    $base = "/api/v1/health/people/{$person->id}";
    $h = fn () => hbapiHeaders($user, HBAPI_SCOPES);
    $file = fn () => UploadedFile::fake()->createWithContent('a.pdf', MedicalFileFixtures::pdf());

    $r = $this->post("$base/documents", ['file' => $file(), 'upload_batch_id' => (string) Str::uuid()], $h())->assertStatus(422);
    expect($r->json('error.errors'))->toBe(['upload_batch_id.health.batch.err_closed']);

    hbapiNext();
    $batch = $this->postJson("$base/upload-batches", [], $h())->json('batch_id');
    hbapiNext();
    $this->post("$base/documents", ['file' => $file(), 'upload_batch_id' => $batch], $h())->assertCreated();
    hbapiNext();
    $dup = $this->post("$base/documents", ['file' => $file(), 'upload_batch_id' => $batch], $h())->assertStatus(422);
    expect($dup->json('error.errors'))->toBe(['upload_batch_id.health.batch.err_duplicate']);

    DB::table('medical_upload_batches')->where('id', $batch)->update(['status' => 'finished']);
    hbapiNext();
    $closed = $this->post("$base/documents", ['file' => UploadedFile::fake()->createWithContent('c.jpg', ImageFixtures::jpeg()), 'upload_batch_id' => $batch], $h())->assertStatus(422);
    expect($closed->json('error.errors'))->toBe(['upload_batch_id.health.batch.err_closed'])
        ->and(count(Storage::disk('medical')->allFiles()))->toBe(count(MedicalDocument::pluck('path')) + count(MedicalDocument::whereNotNull('thumb_path')->pluck('thumb_path')));
});

test('a hidden person, another person\'s batch and an unknown batch are the same 404 on all four capabilities', function () {
    [$user, $person] = hbapiSetup();
    $mine = (string) Str::uuid();
    $other = MedicalSubject::factory()->create(['name' => 'Hidden Person']);
    $theirs = (string) Str::uuid();
    foreach ([[$mine, $person->id], [$theirs, $other->id]] as [$id, $subject]) {
        DB::table('medical_upload_batches')->insert([
            'id' => $id, 'subject_id' => $subject, 'created_by' => $user->id, 'acted_by' => $user->id,
            'status' => 'open', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $h = fn () => hbapiHeaders($user, HBAPI_SCOPES);
    $call = function (string $method, string $url) use ($h) {
        hbapiNext();
        $r = $this->json($method, $url, [], $h());

        return [$r->getStatusCode(), preg_replace('/"request_id":"[^"]*"/', '', $r->getContent())];
    };

    $unknown = (string) Str::uuid();
    foreach ([['GET', ''], ['GET', '/status'], ['DELETE', '']] as [$method, $suffix]) {
        $a = $call($method, "/api/v1/health/people/{$person->id}/upload-batches/$unknown$suffix");
        $b = $call($method, "/api/v1/health/people/{$person->id}/upload-batches/$theirs$suffix");
        $c = $call($method, "/api/v1/health/people/{$other->id}/upload-batches/$theirs$suffix");
        $d = $call($method, "/api/v1/health/people/{$other->id}/upload-batches/$unknown$suffix");
        expect($a[0])->toBe(404)->and($b)->toBe($a)->and($c)->toBe($a)->and($d)->toBe($a);
    }
    $a = $call('POST', "/api/v1/health/people/{$other->id}/upload-batches");
    $b = $call('POST', '/api/v1/health/people/'.Str::uuid().'/upload-batches');
    expect($a[0])->toBe(404)->and($b)->toBe($a)->and(DB::table('medical_upload_batches')->count())->toBe(2);
});

test('creating needs the in-app notice, the consent and the right to change the person: a token never acknowledges it', function () {
    [$user, $person] = hbapiSetup(consent: true, ack: false);
    $url = "/api/v1/health/people/{$person->id}/upload-batches";
    $h = fn () => hbapiHeaders($user, ['health:write', 'health:documents']);

    $r = $this->postJson($url, ['acknowledged' => true, 'providers' => ['codex']], $h())->assertStatus(409);
    expect($r->json('error.errors'))->toBe(['notice_required'])->and(DB::table('medical_upload_batches')->count())->toBe(0)->and(DB::table('ai_notice_acks')->count())->toBe(0);

    DB::table('medical_subjects')->where('id', $person->id)->update(['ai_consent' => false]);
    hbapiNext();
    $r = $this->postJson($url, [], $h())->assertStatus(409);
    expect($r->json('error.errors'))->toBe(['consent_off']);

    hbapiNext();
    $this->postJson($url, [], hbapiHeaders($user, ['health:read', 'health:documents']))->assertForbidden();
});

test('a view-only member cannot create, read or delete a batch and gets the 404 of an unknown one', function () {
    Storage::fake('medical');
    $user = hbapiUser(AccessLevel::View);
    $person = MedicalFixtures::subject(['ai_consent' => true], [[$user, AccessLevel::View]]);
    $id = (string) Str::uuid();
    DB::table('medical_upload_batches')->insert([
        'id' => $id, 'subject_id' => $person->id, 'created_by' => $user->id, 'acted_by' => $user->id,
        'status' => 'open', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $base = "/api/v1/health/people/{$person->id}/upload-batches";
    $h = fn () => hbapiHeaders($user, HBAPI_SCOPES);

    $this->postJson($base, [], $h())->assertStatus(403);
    hbapiNext();
    $this->getJson("$base/$id", $h())->assertNotFound();
    hbapiNext();
    $this->getJson("$base/$id/status", $h())->assertNotFound();
    hbapiNext();
    $this->deleteJson("$base/$id", [], $h())->assertStatus(403);
    expect(DB::table('medical_upload_batches')->count())->toBe(1);
});

test('the 11th batch creation within an hour on one token is 429 and the other batch routes use the sensitive throttle', function () {
    [$user, $person] = hbapiSetup();
    $url = "/api/v1/health/people/{$person->id}/upload-batches";
    $h = hbapiHeaders($user, HBAPI_SCOPES);

    for ($i = 0; $i < 10; $i++) {
        hbapiNext();
        expect($this->postJson($url, [], $h)->getStatusCode())->toBe(201);
    }
    hbapiNext();
    $this->postJson($url, [], $h)->assertStatus(429);

    $caps = collect(app(CapabilityRegistry::class)->all())->keyBy('name');
    expect($caps['health_create_upload_batch']->throttle)->toBe('ai')
        ->and($caps['health_get_upload_batch']->throttle)->toBe('sensitive')
        ->and($caps['health_get_upload_batch_status']->throttle)->toBe('sensitive')
        ->and($caps['health_delete_upload_batch']->throttle)->toBe('sensitive')
        ->and($caps['health_delete_upload_batch']->destructive)->toBeTrue()
        ->and($caps['health_create_upload_batch']->covers)->toBe(['health.batches.store']);
});
