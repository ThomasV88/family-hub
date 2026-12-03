<?php

use App\Access\AccessLevel;
use App\Access\Preset;
use App\Api\CapabilityRegistry;
use App\Models\AuditEntry;
use App\Models\MedicalAllergy;
use App\Models\MedicalDocument;
use App\Models\MedicalSubject;
use App\Models\MedicalVisit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ApiActor;
use Tests\Support\DocumentTextFixtures;
use Tests\Support\HealthDocApi;
use Tests\Support\ImageFixtures;
use Tests\Support\MedicalFileFixtures;
use Tests\Support\MedicalFixtures;

function hdapiUser(AccessLevel $level = AccessLevel::Edit): User
{
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, $level);

    return $user;
}

/** @param  list<string>  $scopes */
function hdapiHeaders(User $u, array $scopes): array
{
    return ApiActor::headers($u, $scopes);
}

function hdapiNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

/** @return array{0: User, 1: MedicalSubject} */
function hdapiSetup(AccessLevel $level = AccessLevel::Edit): array
{
    Storage::fake('medical');
    $user = hdapiUser($level);

    return [$user, MedicalFixtures::subject(['name' => 'Doc Person'], [[$user, $level]])];
}

const HDAPI_ALL = ['health:read', 'health:write', 'health:documents', 'delete'];

test('uploading needs health:write and health:documents, then the document is listed; metadata listing needs only health:read', function () {
    [$user, $person] = hdapiSetup();
    $url = "/api/v1/health/people/{$person->id}/documents";
    $file = fn () => UploadedFile::fake()->createWithContent('scan.pdf', MedicalFileFixtures::pdf());

    $r = $this->post($url, ['file' => $file()], hdapiHeaders($user, ['health:read', 'health:write']))->assertForbidden();
    expect($r->json('error.code'))->toBe('insufficient_scope')->and(MedicalDocument::count())->toBe(0);

    hdapiNext();
    $created = $this->post($url, ['file' => $file(), 'title' => 'My scan'], hdapiHeaders($user, ['health:write', 'health:documents']))->assertCreated();
    expect($created->json('title'))->toBe('My scan')->and($created->json('kind'))->toBe('pdf')
        ->and($created->getContent())->not->toContain('path')->not->toContain('sha256')->not->toContain('.pdf');
    $id = $created->json('id');
    // The stored file is a real file on the medical disk, never reachable by a URL.
    expect(Storage::disk('medical')->exists(MedicalDocument::query()->findOrFail($id)->path))->toBeTrue();

    hdapiNext();
    $list = $this->getJson($url, hdapiHeaders($user, ['health:read']))->assertOk();
    expect(array_column($list->json('data'), 'id'))->toBe([$id])
        ->and($list->json('data.0'))->toHaveKeys(['id', 'kind', 'title', 'visit_id', 'uploaded_on', 'size_bytes', 'permanent_delete']);
});

test('a disguised or oversized upload is refused exactly as on the web and writes nothing', function () {
    [$user, $person] = hdapiSetup();
    $url = "/api/v1/health/people/{$person->id}/documents";
    $h = fn () => (hdapiNext() ?? true) ? hdapiHeaders($user, ['health:write', 'health:documents']) : [];

    $r = $this->post($url, ['file' => UploadedFile::fake()->createWithContent('scan.pdf', "MZ\x90\x00 not a pdf at all")], $h())->assertStatus(422);
    expect($r->json('error.errors'))->toBe(['file.upload.err_type']);

    $big = UploadedFile::fake()->createWithContent('big.pdf', MedicalFileFixtures::pdf().str_repeat('x', (int) config('medical.document_max_bytes') + 10));
    $this->post($url, ['file' => $big], $h())->assertStatus(422);
    $this->post($url, [], $h())->assertStatus(422);

    expect(MedicalDocument::count())->toBe(0)->and(Storage::disk('medical')->allFiles())->toBe([]);
});

test('the original file is streamed as a non-cacheable attachment with the stored bytes, only with health:documents', function () {
    [$user, $person] = hdapiSetup();
    $doc = HealthDocApi::pdf($person, ['title' => 'Blood test results']);
    $url = "/api/v1/health/people/{$person->id}/documents/{$doc->id}/file";

    $this->getJson($url, hdapiHeaders($user, ['health:read']))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');

    hdapiNext();
    $r = $this->get($url, hdapiHeaders($user, ['health:read', 'health:documents']))->assertOk();
    expect($r->streamedContent())->toBe(MedicalFileFixtures::pdfPages(2))
        ->and($r->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($r->headers->get('Cache-Control'))->toContain('no-store')
        ->and($r->headers->get('Content-Disposition'))->toStartWith('attachment;')->toContain('blood-test-results.pdf')
        ->and($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($r->headers->get('Location'))->toBeNull();
});

test('a hidden document, a hidden person and an unknown id are the same 404 on every document read and write', function () {
    [$user, $person] = hdapiSetup();
    $other = hdapiUser();
    $hiddenPerson = MedicalFixtures::subject([], [[$other, AccessLevel::Edit]]);
    $hiddenDoc = HealthDocApi::pdf($hiddenPerson, ['title' => 'ZxHiddenTitle']);
    $mine = HealthDocApi::pdf($person);
    $base = "/api/v1/health/people/{$person->id}/documents";
    $hb = "/api/v1/health/people/{$hiddenPerson->id}/documents";
    $unknown = (string) Str::uuid();
    $calls = [
        ['GET', fn ($b, $d) => "$b/$d/file"], ['GET', fn ($b, $d) => "$b/$d/preview"], ['GET', fn ($b, $d) => "$b/$d/pages/1"],
        ['GET', fn ($b, $d) => "$b/$d/text"], ['PATCH', fn ($b, $d) => "$b/$d"], ['DELETE', fn ($b, $d) => "$b/$d"], ['DELETE', fn ($b, $d) => "$b/$d/text"],
    ];

    foreach ($calls as [$method, $url]) {
        $shape = function (string $path) use ($method, $user): string {
            hdapiNext();
            $r = $this->json($method, $path, ['title' => 'x'], hdapiHeaders($user, HDAPI_ALL));

            return $r->getStatusCode()."\n".$r->getContent();
        };
        $unknownShape = $shape($url($base, $unknown));
        expect($unknownShape)->toStartWith("404\n")
            ->and($shape($url($hb, $hiddenDoc->id)))->toBe($unknownShape)
            ->and($shape($url($hb, $unknown)))->toBe($unknownShape)
            ->and($shape($url($base, $hiddenDoc->id)))->toBe($unknownShape);
    }
    expect($unknownShape)->not->toContain('ZxHidden');
    expect(MedicalDocument::query()->whereKey($hiddenDoc->id)->exists())->toBeTrue()->and(MedicalDocument::query()->whereKey($mine->id)->exists())->toBeTrue();
});

test('image previews and PDF pages are served as attachments; a PDF has no preview and an image no page', function () {
    [$user, $person] = hdapiSetup();
    $image = HealthDocApi::image($person);
    $pdf = HealthDocApi::pdf($person);
    $h = fn () => (hdapiNext() ?? true) ? hdapiHeaders($user, ['health:read', 'health:documents']) : [];
    $base = "/api/v1/health/people/{$person->id}/documents";

    $thumb = $this->get("$base/{$image->id}/preview", $h())->assertOk();
    expect($thumb->headers->get('Content-Type'))->toBe('image/jpeg')->and($thumb->headers->get('Cache-Control'))->toContain('no-store')
        ->and($thumb->streamedContent())->toBe(ImageFixtures::jpeg(16, 12));
    $view = $this->get("$base/{$image->id}/preview?variant=view", $h())->assertOk();
    expect($view->streamedContent())->toBe(ImageFixtures::jpeg());
    $this->getJson("$base/{$image->id}/preview?variant=huge", $h())->assertStatus(422);
    $this->getJson("$base/{$pdf->id}/preview", $h())->assertNotFound();

    $page = $this->get("$base/{$pdf->id}/pages/2", $h())->assertOk();
    expect($page->headers->get('Content-Type'))->toBe('image/jpeg')->and($page->headers->get('Content-Disposition'))->toStartWith('attachment;')
        ->and($page->headers->get('Cache-Control'))->toContain('no-store')->and(substr($page->getContent(), 0, 2))->toBe("\xFF\xD8");
    $this->getJson("$base/{$pdf->id}/pages/3", $h())->assertNotFound();
    $this->getJson("$base/{$image->id}/pages/1", $h())->assertNotFound();
});

test('the recognised text needs health:documents; removing it and deleting a document need the delete grant', function () {
    [$user, $person] = hdapiSetup();
    $doc = HealthDocApi::pdf($person);
    DocumentTextFixtures::save($doc, ['First page text', 'Second page text']);
    $url = "/api/v1/health/people/{$person->id}/documents/{$doc->id}";

    $this->getJson("$url/text", hdapiHeaders($user, ['health:read']))->assertForbidden();
    hdapiNext();
    $text = $this->getJson("$url/text", hdapiHeaders($user, ['health:read', 'health:documents']))->assertOk();
    expect($text->json('pages.0'))->toBe(['page' => 1, 'text' => 'First page text'])->and($text->json('pages_total'))->toBe(2);

    hdapiNext();
    $this->deleteJson("$url/text", [], hdapiHeaders($user, ['health:write', 'health:documents']))->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    hdapiNext();
    $this->deleteJson("$url/text", [], hdapiHeaders($user, ['health:write', 'health:documents', 'delete']))->assertNoContent();
    hdapiNext();
    $this->getJson("$url/text", hdapiHeaders($user, ['health:read', 'health:documents']))->assertNotFound();

    hdapiNext();
    $this->deleteJson($url, [], hdapiHeaders($user, ['health:write']))->assertForbidden();
    hdapiNext();
    $deleted = $this->deleteJson($url, [], hdapiHeaders($user, ['health:write', 'delete']))->assertOk();
    expect($deleted->json('outcome'))->toBe('deleted')->and(MedicalDocument::query()->whereKey($doc->id)->exists())->toBeFalse()
        ->and(Storage::disk('medical')->exists($doc->path))->toBeFalse();
});

test('a document is renamed and attached to a visit with the web rules', function () {
    [$user, $person] = hdapiSetup();
    $doc = HealthDocApi::pdf($person);
    $visit = MedicalVisit::factory()->forSubject($person)->create();
    $url = "/api/v1/health/people/{$person->id}/documents/{$doc->id}";

    $r = $this->patchJson($url, ['title' => 'Renamed', 'visit_id' => $visit->id], hdapiHeaders($user, ['health:write']))->assertOk();
    expect($r->json('title'))->toBe('Renamed')->and($r->json('visit_id'))->toBe($visit->id);

    hdapiNext();
    $this->patchJson($url, [], hdapiHeaders($user, ['health:write']))->assertStatus(422);
    hdapiNext();
    $this->patchJson($url, ['title' => 'Again', 'visit_id' => (string) Str::uuid()], hdapiHeaders($user, ['health:write']))->assertStatus(422);
    hdapiNext();
    $r = $this->patchJson($url, ['title' => 'Detached', 'visit_id' => null], hdapiHeaders($user, ['health:write']))->assertOk();
    expect($r->json('visit_id'))->toBeNull();
});

test('a view-only member lists and downloads but cannot upload, rename, delete or export', function () {
    [$user, $person] = hdapiSetup(AccessLevel::View);
    $doc = HealthDocApi::pdf($person);
    $base = "/api/v1/health/people/{$person->id}";

    $this->getJson("$base/documents", hdapiHeaders($user, HDAPI_ALL))->assertOk();
    hdapiNext();
    $this->get("$base/documents/{$doc->id}/file", hdapiHeaders($user, HDAPI_ALL))->assertOk();
    foreach ([['PATCH', "$base/documents/{$doc->id}", ['title' => 'x']], ['DELETE', "$base/documents/{$doc->id}", []], ['POST', "$base/documents", []]] as [$m, $url, $data]) {
        hdapiNext();
        $this->json($m, $url, $data, hdapiHeaders($user, HDAPI_ALL))->assertStatus(403);
    }
    // Exports and the AI review are View-level capabilities whose handlers need Edit on the person, like the web: a plain 404.
    foreach (["$base/export", "$base/export/print", "$base/export/download"] as $url) {
        hdapiNext();
        $this->getJson($url, hdapiHeaders($user, HDAPI_ALL))->assertNotFound();
    }
    expect(AuditEntry::where('event', 'medical_exported')->count())->toBe(0);
});

test('search returns only visible people\'s hits and needs both health:read and health:documents', function () {
    [$user, $person] = hdapiSetup();
    $other = hdapiUser();
    $hiddenPerson = MedicalFixtures::subject([], [[$other, AccessLevel::Edit]]);
    DocumentTextFixtures::save(HealthDocApi::pdf($person, ['title' => 'Visible report']), ['Take paracetamol daily']);
    DocumentTextFixtures::save(HealthDocApi::pdf($hiddenPerson, ['title' => 'Secret report']), ['Hidden paracetamol ZxHiddenHit']);

    $this->getJson('/api/v1/health/search?q=paracetamol', hdapiHeaders($user, ['health:read']))->assertForbidden();
    hdapiNext();
    $r = $this->getJson('/api/v1/health/search?q=paracetamol', hdapiHeaders($user, ['health:read', 'health:documents']))->assertOk();
    expect(array_column($r->json('data'), 'title'))->toBe(['Visible report'])->and($r->getContent())->not->toContain('ZxHidden')->not->toContain($hiddenPerson->id);
    hdapiNext();
    $none = $this->getJson('/api/v1/health/search', hdapiHeaders($user, ['health:read', 'health:documents']))->assertOk();
    expect($none->json('data'))->toBe([]);
});

test('exports are audited like the web and the download is the web file: attachment, no-store', function () {
    [$user, $person] = hdapiSetup();
    MedicalAllergy::factory()->forSubject($person)->create(['substance' => 'Pollen']);
    $base = "/api/v1/health/people/{$person->id}/export";
    $h = fn () => (hdapiNext() ?? true) ? hdapiHeaders($user, ['health:read', 'health:documents']) : [];

    $web = $this->actingAs($user)->get("/health/people/{$person->id}/export/download?format=json")->assertOk();
    $this->getJson($base, hdapiHeaders($user, ['health:read']))->assertForbidden();
    $show = $this->getJson($base, $h())->assertOk();
    expect($show->json('person.id'))->toBe($person->id);

    $download = $this->get("$base/download?format=json", $h())->assertOk();
    $strip = fn (string $body) => preg_replace('/"generated_at":\s*"[^"]*"/', '', $body);
    expect($strip($download->getContent()))->toBe($strip($web->getContent()))
        ->and($download->headers->get('Content-Disposition'))->toStartWith('attachment;')->toContain('health-export-all-')
        ->and($download->headers->get('Cache-Control'))->toContain('no-store')->and($download->headers->get('X-Content-Type-Options'))->toBe('nosniff');
    $md = $this->get("$base/download?format=md", $h())->assertOk();
    expect($md->headers->get('Content-Type'))->toContain('text/markdown');
    $print = $this->getJson("$base/print", $h())->assertOk();
    expect($print->json())->not->toHaveKey('generated_at');
    $this->getJson("$base/download?format=exe", $h())->assertStatus(422);

    expect(AuditEntry::where('event', 'medical_exported')->where('meta->subject', $person->id)->count())->toBe(4);
});

test('the audit rows hold ids only and no title, file name or search text', function () {
    [$user, $person] = hdapiSetup();
    $marker = 'ZxMarker'.bin2hex(random_bytes(5));
    $doc = HealthDocApi::pdf($person, ['title' => $marker.' title']);
    DocumentTextFixtures::save($doc, [$marker.' recognised']);
    $url = "/api/v1/health/people/{$person->id}/documents/{$doc->id}";

    $this->getJson("$url/text", hdapiHeaders($user, ['health:read', 'health:documents']))->assertOk();
    hdapiNext();
    $this->get("$url/file", hdapiHeaders($user, ['health:read', 'health:documents']))->assertOk();
    hdapiNext();
    $this->getJson("/api/v1/health/search?q={$marker}", hdapiHeaders($user, ['health:read', 'health:documents']))->assertOk();
    hdapiNext();
    $this->patchJson($url, ['title' => $marker.' renamed'], hdapiHeaders($user, ['health:write']))->assertOk();

    foreach (AuditEntry::all() as $row) {
        expect(json_encode($row->toArray()))->not->toContain($marker);
    }
    $call = AuditEntry::where('event', 'api_call')->where('meta->capability', 'health_get_document_file')->sole();
    expect($call->meta['subject'])->toBe($person->id)->and($call->meta['document'])->toBe($doc->id)->and($call->meta['outcome'])->toBe('allowed');
    expect(DB::table('medical_documents')->where('id', $doc->id)->value('title'))->toBe($marker.' renamed');
});

test('every health document capability is registered with its scopes, the sensitive throttle and no covers gap', function () {
    $caps = collect(app(CapabilityRegistry::class)->all())->filter(fn ($c) => str_starts_with($c->name, 'health_'))->keyBy('name');
    $docs = $caps->only(['health_get_document_file', 'health_get_document_preview', 'health_get_document_page', 'health_get_document_text', 'health_search', 'health_get_export', 'health_get_export_print', 'health_download_export', 'health_get_ai_review']);

    expect($docs)->toHaveCount(9);
    foreach ($docs as $cap) {
        expect($cap->scopes)->toContain('health:documents', 'health:read')->and($cap->throttle)->toBe('sensitive');
    }
    expect($caps['health_upload_document']->scopes)->toBe(['health:write', 'health:documents'])
        ->and($caps['health_list_documents']->scopes)->toBe(['health:read'])
        ->and($caps['health_delete_document']->destructive)->toBeTrue()
        ->and($caps['health_delete_document_text']->destructive)->toBeTrue()
        ->and($caps['health_start_ai_run']->throttle)->toBe('ai');
    foreach (['health_get_document_file', 'health_get_document_preview', 'health_get_document_page', 'health_download_export'] as $name) {
        expect($caps[$name]->responseType)->toBe('file');
    }
});
