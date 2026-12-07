<?php

use App\Access\AccessLevel;
use App\Access\Preset;
use App\Models\AuditEntry;
use App\Models\MedicalDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApiActor;
use Tests\Support\DocumentTextFixtures;
use Tests\Support\MedicalApiPrivacy;
use Tests\Support\MedicalFileFixtures;
use Tests\Support\MedicalFixtures;

/*
 * Health content written through the API reaches neither a log file nor an audit row, and a validation refusal does not
 * echo the value that caused it. The marker is unique to the test; every log file under storage/logs is scanned.
 */
beforeEach(function () {
    $this->logFile = storage_path('logs/health-api-log-scan.log');
    File::delete($this->logFile);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->logFile, 'logging.channels.single.level' => 'debug']);
});

afterEach(fn () => File::delete($this->logFile));

/** @return array<string, int> */
function hlsOffsets(): array
{
    $offsets = [];
    foreach (glob(storage_path('logs/*.log')) ?: [] as $file) {
        $offsets[$file] = filesize($file);
    }

    return $offsets;
}

function hlsGrowth(array $offsets): string
{
    $text = '';
    foreach (glob(storage_path('logs/*.log')) ?: [] as $file) {
        $from = $offsets[$file] ?? 0;
        if (filesize($file) > $from) {
            $handle = fopen($file, 'rb');
            fseek($handle, $from);
            $text .= stream_get_contents($handle);
            fclose($handle);
        }
    }

    return $text;
}

it('keeps a marker written through create and update of a visit and an allergy out of every log file and every audit row', function () {
    $marker = 'ZxLogMarker'.bin2hex(random_bytes(6));
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, AccessLevel::Edit);
    $person = MedicalFixtures::subject([], [[$user, AccessLevel::Edit]]);
    $scopes = ['health:read', 'health:write'];
    $base = "/api/v1/health/people/{$person->id}";
    $before = hlsOffsets();
    $headers = fn () => (MedicalApiPrivacy::fresh() ?? true) ? ApiActor::headers($user, $scopes) : [];

    $visit = $this->postJson("$base/visits", ['visited_on' => '2026-01-10', 'specialty_key' => 'other', 'specialty_other' => "{$marker}-spec", 'doctor' => "{$marker}-doc", 'diagnosis' => "{$marker}-dx", 'notes' => "{$marker}-notes"], $headers())->assertCreated()->json();
    $this->patchJson("$base/visits/{$visit['id']}", ['visited_on' => '2026-01-11', 'specialty_key' => 'cardiology', 'notes' => "{$marker}-notes2"], $headers())->assertOk();
    $allergy = $this->postJson("$base/allergies", ['substance' => "{$marker}-sub", 'reaction' => "{$marker}-react", 'severity' => 'mild'], $headers())->assertCreated()->json();
    $this->patchJson("$base/allergies/{$allergy['id']}", ['substance' => "{$marker}-sub2", 'reaction' => "{$marker}-react2", 'severity' => 'severe'], $headers())->assertOk();
    $this->getJson($base, $headers())->assertOk()->assertJsonFragment(['doctor' => "{$marker}-doc"]);

    // The marker really was stored (so the scan proves something) ...
    expect(DB::table('medical_visits')->where('id', $visit['id'])->value('doctor'))->toBe("{$marker}-doc");
    // ... and is in no log file ...
    expect(hlsGrowth($before))->not->toContain($marker)->and(File::exists($this->logFile) ? File::get($this->logFile) : '')->not->toContain($marker);
    // ... and in no audit row.
    foreach (AuditEntry::all() as $row) {
        expect(json_encode($row->toArray()))->not->toContain($marker);
    }
    expect(AuditEntry::where('event', 'api_call')->where('module', 'health')->where('meta->subject', $person->id)->count())->toBe(5);
});

it('does not echo the marker when a too long field is refused with 422', function () {
    $marker = 'ZxLogMarker'.bin2hex(random_bytes(6));
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, AccessLevel::Edit);
    $person = MedicalFixtures::subject([], [[$user, AccessLevel::Edit]]);
    $before = hlsOffsets();
    $long = $marker.str_repeat('x', 5000);

    $r1 = $this->postJson("/api/v1/health/people/{$person->id}/visits", ['visited_on' => '2026-01-10', 'specialty_key' => 'cardiology', 'notes' => $long], ApiActor::headers($user, ['health:read', 'health:write']))->assertStatus(422);
    MedicalApiPrivacy::fresh();
    // A value the web rules refuse (not just the capability shape): an unknown specialty and a marker date.
    $r2 = $this->postJson("/api/v1/health/people/{$person->id}/visits", ['visited_on' => $marker, 'specialty_key' => $marker], ApiActor::headers($user, ['health:read', 'health:write']))->assertStatus(422);
    MedicalApiPrivacy::fresh();
    $r3 = $this->postJson('/api/v1/health/people', ['name' => $long], ApiActor::headers($user, ['health:read', 'health:write']))->assertStatus(422);

    foreach ([$r1, $r2, $r3] as $r) {
        expect($r->getContent())->not->toContain($marker);
    }
    expect(hlsGrowth($before))->not->toContain($marker);
    foreach (AuditEntry::all() as $row) {
        expect(json_encode($row->toArray()))->not->toContain($marker);
    }
    expect(DB::table('medical_visits')->count())->toBe(0);
});

it('keeps a marker in a document title, recognised text, search query and refused upload out of every log file and audit row (17-17)', function () {
    $marker = 'ZxLogMarker'.bin2hex(random_bytes(6));
    Storage::fake('medical');
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, AccessLevel::Edit);
    $person = MedicalFixtures::subject([], [[$user, AccessLevel::Edit]]);
    $scopes = ['health:read', 'health:write', 'health:documents'];
    $base = "/api/v1/health/people/{$person->id}";
    $before = hlsOffsets();
    $headers = fn () => (MedicalApiPrivacy::fresh() ?? true) ? ApiActor::headers($user, $scopes) : [];

    $doc = $this->post("$base/documents", ['file' => UploadedFile::fake()->createWithContent("{$marker}.pdf", MedicalFileFixtures::pdf()), 'title' => "{$marker}-title"], $headers())->assertCreated()->json();
    DocumentTextFixtures::save(MedicalDocument::query()->findOrFail($doc['id']), ["{$marker}-recognised text"]);
    $this->getJson("$base/documents/{$doc['id']}/text", $headers())->assertOk()->assertJsonFragment(['text' => "{$marker}-recognised text"]);
    $this->getJson('/api/v1/health/search?q='.$marker.'-recognised', $headers())->assertOk();
    $this->patchJson("$base/documents/{$doc['id']}", ['title' => "{$marker}-renamed"], $headers())->assertOk();
    $this->get("$base/documents/{$doc['id']}/file", $headers())->assertOk();
    $refused = $this->post("$base/documents", ['file' => UploadedFile::fake()->createWithContent("{$marker}.pdf", "MZ {$marker}")], $headers())->assertStatus(422);
    $this->patchJson("$base/documents/{$doc['id']}", ['title' => $marker.str_repeat('x', 300)], $headers())->assertStatus(422);

    expect(DB::table('medical_documents')->where('id', $doc['id'])->value('title'))->toBe("{$marker}-renamed")
        ->and($refused->getContent())->not->toContain($marker)
        ->and(hlsGrowth($before))->not->toContain($marker)
        ->and(File::exists($this->logFile) ? File::get($this->logFile) : '')->not->toContain($marker);
    foreach (AuditEntry::all() as $row) {
        expect(json_encode($row->toArray()))->not->toContain($marker);
    }
});
