<?php

use App\Models\MedicalAiExtraction;
use App\Models\MedicalSubject;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DocumentTextFixtures;
use Tests\Support\HealthDocApi;
use Tests\Support\MedicalFileFixtures;
use Tests\Support\MedicalFixtures;

// REST API rows for the Health documents, text, search, exports and AI (real Bearer tokens per role, see
// EndpointMatrixTest). Statuses are literal on purpose. Health is a sensitive module and NO preset holds it: every row's
// params or data closure grants the parent Health edit and a person, so the parent is the only role that gets through;
// every other role (and the admin) is refused with 403. Files live on the fake medical disk; AI runs are only queued
// rows (the job bus is faked), never a CLI call.

$hdapi = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];

/** The parent's person plus a document of the given kind (pdf, image) and optionally a ready AI proposal, saved text, ... */
$hdapiParams = function (string $kind = 'pdf', array $with = []) {
    return function (array $users) use ($kind, $with): array {
        Storage::fake('medical');
        $params = MedicalFixtures::matrixParent($users);
        $subject = MedicalSubject::query()->findOrFail($params['person']);
        $document = $kind === 'image' ? HealthDocApi::image($subject) : HealthDocApi::pdf($subject);
        $params['document'] = (string) $document->getKey();
        if (in_array('text', $with, true)) {
            DocumentTextFixtures::save($document, ['Matrix page one', 'Matrix page two']);
        }
        if (in_array('consent', $with, true)) {
            $subject->forceFill(['ai_consent' => true])->save();
            HealthDocApi::acknowledge($users['parent']);
        }
        if (in_array('ready', $with, true)) {
            $params['extraction'] = (string) HealthDocApi::ready($document)->getKey();
        }
        if (in_array('queued', $with, true)) {
            $params['extraction'] = (string) MedicalAiExtraction::factory()->forDocument($document)->queued()->create()->getKey();
        }

        return $params;
    };
};

$read = ['health:read'];
$readDocs = ['health:read', 'health:documents'];
$writeDocs = ['health:write', 'health:documents'];
$write = ['health:write'];
$u = '/api/v1/health/people/{person}';
$entry = ['entry' => 'visit-0'];

return [
    'api.health_list_documents' => ['method' => 'GET', 'uri' => $u.'/documents', 'auth' => 'bearer', 'scopes' => $read, 'params' => $hdapiParams(), 'expect' => $hdapi(200)],
    'api.health_upload_document' => [
        'method' => 'POST', 'uri' => $u.'/documents', 'auth' => 'bearer', 'scopes' => $writeDocs,
        'params' => function (array $users): array {
            Storage::fake('medical');

            return MedicalFixtures::matrixParent($users);
        },
        'data' => fn (array $users) => ['file' => UploadedFile::fake()->createWithContent('scan.pdf', MedicalFileFixtures::pdf()), 'title' => 'Matrix upload'],
        'expect' => $hdapi(201),
    ],
    'api.health_update_document' => ['method' => 'PATCH', 'uri' => $u.'/documents/{document}', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hdapiParams(), 'data' => ['title' => 'Matrix renamed'], 'expect' => $hdapi(200)],
    'api.health_delete_document' => ['method' => 'DELETE', 'uri' => $u.'/documents/{document}', 'auth' => 'bearer', 'scopes' => ['health:write', 'delete'], 'params' => $hdapiParams(), 'expect' => $hdapi(200)],
    'api.health_get_document_file' => ['method' => 'GET', 'uri' => $u.'/documents/{document}/file', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams(), 'expect' => $hdapi(200)],
    'api.health_get_document_preview' => ['method' => 'GET', 'uri' => $u.'/documents/{document}/preview', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams('image'), 'expect' => $hdapi(200)],
    'api.health_get_document_page' => ['method' => 'GET', 'uri' => $u.'/documents/{document}/pages/1', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams(), 'expect' => $hdapi(200)],
    'api.health_get_document_text' => ['method' => 'GET', 'uri' => $u.'/documents/{document}/text', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams('pdf', ['text']), 'expect' => $hdapi(200)],
    'api.health_delete_document_text' => ['method' => 'DELETE', 'uri' => $u.'/documents/{document}/text', 'auth' => 'bearer', 'scopes' => ['health:write', 'health:documents', 'delete'], 'params' => $hdapiParams('pdf', ['text']), 'expect' => $hdapi(204)],
    'api.health_search' => ['method' => 'GET', 'uri' => '/api/v1/health/search?q=matrix', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams('pdf', ['text']), 'expect' => $hdapi(200)],
    'api.health_start_ai_run' => ['method' => 'POST', 'uri' => $u.'/documents/{document}/ai', 'auth' => 'bearer', 'scopes' => $writeDocs, 'params' => $hdapiParams('pdf', ['consent']), 'expect' => $hdapi(202)],
    'api.health_cancel_ai_run' => ['method' => 'POST', 'uri' => $u.'/ai/{extraction}/cancel', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hdapiParams('pdf', ['queued']), 'expect' => $hdapi(200)],
    'api.health_get_ai_status' => ['method' => 'GET', 'uri' => $u.'/ai-status', 'auth' => 'bearer', 'scopes' => $read, 'params' => $hdapiParams('pdf', ['ready']), 'expect' => $hdapi(200)],
    'api.health_get_ai_review' => ['method' => 'GET', 'uri' => $u.'/documents/{document}/review', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams('pdf', ['ready']), 'expect' => $hdapi(200)],
    'api.health_accept_ai_entry' => ['method' => 'POST', 'uri' => $u.'/ai/{extraction}/accept', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hdapiParams('pdf', ['ready']), 'data' => $entry, 'expect' => $hdapi(200)],
    'api.health_reject_ai_entry' => ['method' => 'POST', 'uri' => $u.'/ai/{extraction}/reject', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hdapiParams('pdf', ['ready']), 'data' => $entry, 'expect' => $hdapi(200)],
    'api.health_undo_ai_entry' => ['method' => 'POST', 'uri' => $u.'/ai/{extraction}/undo', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hdapiParams('pdf', ['ready']), 'data' => $entry, 'expect' => $hdapi(200)],
    'api.health_get_export' => ['method' => 'GET', 'uri' => $u.'/export', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams(), 'expect' => $hdapi(200)],
    'api.health_get_export_print' => ['method' => 'GET', 'uri' => $u.'/export/print', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams(), 'expect' => $hdapi(200)],
    'api.health_download_export' => ['method' => 'GET', 'uri' => $u.'/export/download', 'auth' => 'bearer', 'scopes' => $readDocs, 'params' => $hdapiParams(), 'expect' => $hdapi(200)],
];
