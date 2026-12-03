<?php

use App\Access\AccessLevel;
use App\Models\MedicalAllergy;
use App\Models\MedicalMedication;
use App\Models\MedicalSubject;
use App\Models\MedicalVaccination;
use App\Models\MedicalVisit;
use Tests\Support\MedicalFixtures;

// REST API rows for the Health records (real Bearer tokens per role, see EndpointMatrixTest). Statuses are literal on purpose.
// Health is a sensitive module and NO preset holds it: every row's params or data closure grants the parent Health edit and a
// person, so the parent is the only role that gets through; every other role (and the admin) is refused with 403.

$hrapiGrant = fn (array $users): array => MedicalFixtures::matrixParent($users);
$hrapiRecord = function (string $kind, array $attrs = []) {
    return function (array $users) use ($kind, $attrs): array {
        $params = MedicalFixtures::matrixParent($users);
        $subject = MedicalSubject::query()->findOrFail($params['person']);

        return $params + match ($kind) {
            'visit' => ['visit' => (string) MedicalVisit::factory()->forSubject($subject)->create($attrs)->getKey()],
            'allergy' => ['allergy' => (string) MedicalAllergy::factory()->forSubject($subject)->create($attrs)->getKey()],
            'medication' => ['medication' => (string) MedicalMedication::factory()->forSubject($subject)->create($attrs)->getKey()],
            'vaccination' => ['vaccination' => (string) MedicalVaccination::factory()->forSubject($subject)->create($attrs)->public_id],
        };
    };
};
$hrapiArchivedPerson = function (array $users): array {
    $parent = $users['parent'];
    MedicalFixtures::grantHealth($parent);

    return ['person' => (string) MedicalFixtures::subject(['archived_at' => now()], [[$parent, AccessLevel::Edit]])->getKey()];
};

$hrapi = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];
$read = ['health:read'];
$write = ['health:write'];
$delete = ['health:write', 'delete'];
$u = '/api/v1/health/people/{person}';

$visit = ['visited_on' => '2026-01-10', 'specialty_key' => 'cardiology', 'doctor' => 'Matrix'];
$allergy = ['substance' => 'Matrix pollen', 'severity' => 'mild'];
$medication = ['name' => 'Matrix med'];
$vaccination = ['vaccine' => 'Matrix vaccine', 'given_on' => '2026-01-10'];

return [
    'api.health_list_people' => ['method' => 'GET', 'uri' => '/api/v1/health/people', 'auth' => 'bearer', 'scopes' => $read, 'params' => $hrapiGrant, 'expect' => $hrapi(200)],
    'api.health_get_person' => ['method' => 'GET', 'uri' => $u, 'auth' => 'bearer', 'scopes' => $read, 'params' => $hrapiGrant, 'expect' => $hrapi(200)],
    'api.health_create_person' => [
        'method' => 'POST', 'uri' => '/api/v1/health/people', 'auth' => 'bearer', 'scopes' => $write,
        'data' => function (array $users): array {
            MedicalFixtures::grantHealth($users['parent']);

            return ['name' => 'Matrix person'];
        },
        'expect' => $hrapi(201),
    ],
    'api.health_update_person' => ['method' => 'PATCH', 'uri' => $u, 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiGrant, 'data' => ['name' => 'Matrix renamed'], 'expect' => $hrapi(200)],
    'api.health_delete_person' => ['method' => 'DELETE', 'uri' => $u, 'auth' => 'bearer', 'scopes' => $delete, 'params' => $hrapiGrant, 'expect' => $hrapi(200)],
    'api.health_restore_person' => ['method' => 'POST', 'uri' => $u.'/restore', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiArchivedPerson, 'expect' => $hrapi(200)],
    'api.health_restore_record' => [
        'method' => 'POST', 'uri' => $u.'/archive/{record}/restore', 'auth' => 'bearer', 'scopes' => $write,
        'params' => function (array $users): array {
            $params = MedicalFixtures::matrixParent($users);
            $visit = MedicalVisit::factory()->create(['subject_id' => $params['person'], 'created_at' => now()->subDays(30), 'archived_at' => now()]);

            return $params + ['record' => (string) $visit->getKey()];
        },
        'data' => ['type' => 'visit'], 'expect' => $hrapi(200),
    ],
    'api.health_get_emergency_card' => ['method' => 'GET', 'uri' => $u.'/emergency-card', 'auth' => 'bearer', 'scopes' => $read, 'params' => $hrapiGrant, 'expect' => $hrapi(200)],

    'api.health_create_visit' => ['method' => 'POST', 'uri' => $u.'/visits', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiGrant, 'data' => $visit, 'expect' => $hrapi(201)],
    'api.health_update_visit' => ['method' => 'PATCH', 'uri' => $u.'/visits/{visit}', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('visit'), 'data' => $visit, 'expect' => $hrapi(200)],
    'api.health_delete_visit' => ['method' => 'DELETE', 'uri' => $u.'/visits/{visit}', 'auth' => 'bearer', 'scopes' => $delete, 'params' => $hrapiRecord('visit'), 'expect' => $hrapi(200)],
    'api.health_verify_visit' => ['method' => 'POST', 'uri' => $u.'/visits/{visit}/verify', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('visit', ['source' => 'ai', 'verified_at' => null]), 'expect' => $hrapi(200)],

    'api.health_create_allergy' => ['method' => 'POST', 'uri' => $u.'/allergies', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiGrant, 'data' => $allergy, 'expect' => $hrapi(201)],
    'api.health_update_allergy' => ['method' => 'PATCH', 'uri' => $u.'/allergies/{allergy}', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('allergy'), 'data' => $allergy, 'expect' => $hrapi(200)],
    'api.health_delete_allergy' => ['method' => 'DELETE', 'uri' => $u.'/allergies/{allergy}', 'auth' => 'bearer', 'scopes' => $delete, 'params' => $hrapiRecord('allergy'), 'expect' => $hrapi(200)],
    'api.health_verify_allergy' => ['method' => 'POST', 'uri' => $u.'/allergies/{allergy}/verify', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('allergy', ['source' => 'ai', 'verified_at' => null]), 'expect' => $hrapi(200)],

    'api.health_create_medication' => ['method' => 'POST', 'uri' => $u.'/medications', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiGrant, 'data' => $medication, 'expect' => $hrapi(201)],
    'api.health_update_medication' => ['method' => 'PATCH', 'uri' => $u.'/medications/{medication}', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('medication'), 'data' => $medication, 'expect' => $hrapi(200)],
    'api.health_delete_medication' => ['method' => 'DELETE', 'uri' => $u.'/medications/{medication}', 'auth' => 'bearer', 'scopes' => $delete, 'params' => $hrapiRecord('medication'), 'expect' => $hrapi(200)],
    'api.health_verify_medication' => ['method' => 'POST', 'uri' => $u.'/medications/{medication}/verify', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('medication', ['source' => 'ai', 'verified_at' => null]), 'expect' => $hrapi(200)],

    'api.health_create_vaccination' => ['method' => 'POST', 'uri' => $u.'/vaccinations', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiGrant, 'data' => $vaccination, 'expect' => $hrapi(201)],
    'api.health_update_vaccination' => ['method' => 'PATCH', 'uri' => $u.'/vaccinations/{vaccination}', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('vaccination'), 'data' => $vaccination, 'expect' => $hrapi(200)],
    'api.health_delete_vaccination' => ['method' => 'DELETE', 'uri' => $u.'/vaccinations/{vaccination}', 'auth' => 'bearer', 'scopes' => $delete, 'params' => $hrapiRecord('vaccination'), 'expect' => $hrapi(200)],
    'api.health_mark_vaccination_given' => ['method' => 'POST', 'uri' => $u.'/vaccinations/{vaccination}/given', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('vaccination'), 'data' => ['given_on' => '2026-02-02'], 'expect' => $hrapi(200)],
    'api.health_verify_vaccination' => ['method' => 'POST', 'uri' => $u.'/vaccinations/{vaccination}/verify', 'auth' => 'bearer', 'scopes' => $write, 'params' => $hrapiRecord('vaccination', ['source' => 'ai', 'verified_at' => null]), 'expect' => $hrapi(200)],
];
