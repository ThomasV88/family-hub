<?php

use App\Models\MedicalAiExtraction;
use App\Models\MedicalDocument;
use App\Models\MedicalSubject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MedicalFixtures;

// REST API rows for the upload-batch item review (plan 17-34; real Bearer tokens per role, see EndpointMatrixTest).
// Same fixture as the web matrix (health-batches.php): the parent has Health edit, a person with AI consent and the in-app
// notice acknowledged, and one open batch with one item that has a ready proposal. Statuses are literal on purpose; only the
// parent gets through, every other role is refused with 403. The rescan/continue rows run with the sync queue like the web rows.

$hbiapi = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];

$hbiapiParams = function (array $users): array {
    $params = MedicalFixtures::matrixParent($users);
    MedicalSubject::query()->whereKey($params['person'])->update(['ai_consent' => true]);
    DB::table('ai_notice_acks')->insertOrIgnore(['user_id' => $users['parent']->id]);
    $batch = (string) Str::uuid();
    DB::table('medical_upload_batches')->insert([
        'id' => $batch, 'subject_id' => $params['person'], 'created_by' => $users['parent']->id, 'acted_by' => $users['parent']->id,
        'status' => 'open', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $document = MedicalDocument::factory()->pdf()->create(['subject_id' => $params['person'], 'upload_batch_id' => $batch]);
    $payload = [
        'schema_version' => 1, 'document_date' => null, 'specialty_key' => null,
        'visits' => [['visited_on' => '2026-01-05', 'doctor' => null, 'specialty_key' => 'general_practice', 'specialty_other' => null, 'diagnosis' => null, 'notes' => null]],
        'medications' => [], 'allergies' => [], 'vaccinations' => [],
    ];
    $extraction = MedicalAiExtraction::factory()->forDocument($document)->ready($payload, 1)->create(['started_by' => $users['parent']->id]);
    DB::table('medical_ai_extractions')->where('id', $extraction->getKey())->update(['upload_batch_id' => $batch]);
    $item = (string) Str::uuid();
    DB::table('medical_upload_batch_items')->insert([
        'id' => $item, 'batch_id' => $batch, 'document_id' => $document->getKey(), 'position' => 1, 'state' => 'sent',
        'extraction_id' => $extraction->getKey(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $params + ['batch' => $batch, 'item' => $item];
};

$u = '/api/v1/health/people/{person}/upload-batches/{batch}';
$w = ['health:write', 'health:documents'];

return [
    'api.health_set_batch_current' => ['method' => 'PUT', 'uri' => $u.'/current', 'auth' => 'bearer', 'scopes' => $w, 'params' => $hbiapiParams, 'data' => fn (array $users, array $params) => ['item_id' => $params['item']], 'expect' => $hbiapi(204)],
    'api.health_set_batch_choices' => ['method' => 'PUT', 'uri' => $u.'/items/{item}/choices', 'auth' => 'bearer', 'scopes' => $w, 'params' => $hbiapiParams, 'data' => ['choices' => ['visit-0' => ['decision' => 'reject']]], 'expect' => $hbiapi(200)],
    'api.health_set_batch_adjustments' => ['method' => 'PUT', 'uri' => $u.'/items/{item}/adjustments', 'auth' => 'bearer', 'scopes' => $w, 'params' => $hbiapiParams, 'data' => ['brightness' => 110, 'contrast' => 100, 'bw' => false], 'expect' => $hbiapi(200)],
    'api.health_rescan_batch_item' => ['method' => 'POST', 'uri' => $u.'/items/{item}/rescan', 'auth' => 'bearer', 'scopes' => $w, 'params' => $hbiapiParams, 'data' => [], 'expect' => $hbiapi(202)],
    'api.health_continue_batch_item' => ['method' => 'POST', 'uri' => $u.'/items/{item}/continue', 'auth' => 'bearer', 'scopes' => $w, 'params' => $hbiapiParams, 'data' => [], 'expect' => $hbiapi(200)],
    'api.health_remove_batch_item' => ['method' => 'DELETE', 'uri' => $u.'/items/{item}', 'auth' => 'bearer', 'scopes' => [...$w, 'delete'], 'params' => $hbiapiParams, 'expect' => $hbiapi(204)],
];
