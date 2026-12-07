<?php

use App\Models\MedicalSubject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MedicalFixtures;

// REST API rows for the Health upload-batch lifecycle (plan 17-27; real Bearer tokens per role, see EndpointMatrixTest).
// Statuses are literal on purpose. No preset holds Health: the parent gets Health edit, a person with AI consent and the
// in-app notice acknowledged, so the parent is the only role that gets through; everyone else is refused with 403. Nothing
// here starts an AI CLI: a batch is only rows.

$hbapi = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];

/** The parent's person with consent and the notice acknowledged, and optionally one open batch. */
$hbapiParams = function (bool $batch) {
    return function (array $users) use ($batch): array {
        $params = MedicalFixtures::matrixParent($users);
        MedicalSubject::query()->whereKey($params['person'])->update(['ai_consent' => true]);
        DB::table('ai_notice_acks')->insertOrIgnore(['user_id' => $users['parent']->id]);
        if ($batch) {
            $params['batch'] = (string) Str::uuid();
            DB::table('medical_upload_batches')->insert([
                'id' => $params['batch'], 'subject_id' => $params['person'], 'created_by' => $users['parent']->id, 'acted_by' => $users['parent']->id,
                'status' => 'open', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $params;
    };
};

$u = '/api/v1/health/people/{person}/upload-batches';

return [
    'api.health_create_upload_batch' => ['method' => 'POST', 'uri' => $u, 'auth' => 'bearer', 'scopes' => ['health:write', 'health:documents'], 'params' => $hbapiParams(false), 'expect' => $hbapi(201)],
    'api.health_get_upload_batch' => ['method' => 'GET', 'uri' => $u.'/{batch}', 'auth' => 'bearer', 'scopes' => ['health:read', 'health:documents'], 'params' => $hbapiParams(true), 'expect' => $hbapi(200)],
    'api.health_get_upload_batch_status' => ['method' => 'GET', 'uri' => $u.'/{batch}/status', 'auth' => 'bearer', 'scopes' => ['health:read', 'health:documents'], 'params' => $hbapiParams(true), 'expect' => $hbapi(200)],
    'api.health_delete_upload_batch' => ['method' => 'DELETE', 'uri' => $u.'/{batch}', 'auth' => 'bearer', 'scopes' => ['health:write', 'health:documents', 'delete'], 'params' => $hbapiParams(true), 'expect' => $hbapi(200)],
];
