<?php

use App\Access\AccessLevel;
use App\Access\Preset;
use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\ApiParity;
use App\Api\Capabilities\Health\HealthDocumentCapabilities;
use App\Api\CapabilityRegistry;
use App\Models\AuditEntry;
use App\Models\MedicalAllergy;
use App\Models\MedicalMedication;
use App\Models\MedicalSubject;
use App\Models\MedicalVaccination;
use App\Models\MedicalVisit;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Support\ApiActor;
use Tests\Support\MedicalFixtures;

function hrapiUser(AccessLevel $level = AccessLevel::Edit): User
{
    $user = User::factory()->withPreset(Preset::Parent)->create();
    MedicalFixtures::grantHealth($user, $level);

    return $user;
}

function hrapiHeaders(User $u, bool $write = true, bool $delete = false): array
{
    $scopes = ['health:read'];
    if ($write) {
        $scopes[] = 'health:write';
    }
    if ($delete) {
        $scopes[] = 'delete';
    }

    return ApiActor::headers($u, $scopes);
}

function hrapiNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function hrapiPerson(User $user, array $attrs = [], AccessLevel $level = AccessLevel::Edit): MedicalSubject
{
    return MedicalFixtures::subject($attrs, [[$user, $level]]);
}

test('health:read lists the people the member may see and reads a person with grouped records, never a hidden person', function () {
    $user = hrapiUser();
    $other = hrapiUser();
    $mine = hrapiPerson($user, ['name' => 'Visible Vera']);
    $hidden = hrapiPerson($other, ['name' => 'ZxHiddenHenry']);
    $visit = MedicalVisit::factory()->forSubject($mine)->specialty('cardiology')->create(['doctor' => 'Dr Seen']);
    MedicalVisit::factory()->forSubject($hidden)->create(['doctor' => 'ZxHiddenDoc']);
    MedicalAllergy::factory()->forSubject($mine)->create(['substance' => 'Pollen']);
    MedicalMedication::factory()->forSubject($mine)->ongoing()->create(['name' => 'Aspirin']);
    $vaccination = MedicalVaccination::factory()->forSubject($mine)->create(['vaccine' => 'Tetanus']);
    $h = hrapiHeaders($user, false);

    $list = $this->getJson('/api/v1/health/people', $h)->assertOk();
    expect(collect($list->json('data'))->pluck('name')->all())->toBe(['Visible Vera']);

    $person = $this->getJson("/api/v1/health/people/{$mine->id}", $h)->assertOk();
    expect($person->json('person.name'))->toBe('Visible Vera')
        ->and($person->json('visits.0.id'))->toBe($visit->id)
        ->and($person->json('visits.0.doctor'))->toBe('Dr Seen')
        ->and($person->json('visits.0.provenance'))->toBe(['source' => 'manual', 'verification' => 'manual'])
        ->and($person->json('allergies.0.substance'))->toBe('Pollen')
        ->and($person->json('medications.0.name'))->toBe('Aspirin')
        ->and($person->json('vaccinations.0.id'))->toBe($vaccination->public_id)
        ->and($person->json('has_more'))->toBe(['visits' => false, 'allergies' => false, 'medications' => false, 'vaccinations' => false]);
    foreach ([$list, $person] as $r) {
        expect($r->getContent())->not->toContain('ZxHidden')->not->toContain($hidden->id);
    }

    hrapiNext();
    $this->getJson("/api/v1/health/people/{$hidden->id}", $h)->assertNotFound();
});

test('a long record list is paged with section, limit and cursor', function () {
    $user = hrapiUser();
    $person = hrapiPerson($user);
    foreach (range(1, 5) as $i) {
        MedicalVisit::factory()->forSubject($person)->create(['visited_on' => "2026-01-0{$i}"]);
    }
    $h = hrapiHeaders($user, false);

    $first = $this->getJson("/api/v1/health/people/{$person->id}?limit=2", $h)->assertOk();
    expect($first->json('visits'))->toHaveCount(2)->and($first->json('has_more.visits'))->toBeTrue();

    $page1 = $this->getJson("/api/v1/health/people/{$person->id}?section=visits&limit=2", $h)->assertOk();
    $page2 = $this->getJson("/api/v1/health/people/{$person->id}?section=visits&limit=2&cursor=".$page1->json('next_cursor'), $h)->assertOk();
    expect($page1->json('data'))->toHaveCount(2)->and($page2->json('data'))->toHaveCount(2)
        ->and(array_intersect(array_column($page1->json('data'), 'id'), array_column($page2->json('data'), 'id')))->toBe([]);
    $this->getJson("/api/v1/health/people/{$person->id}?section=nothing", $h)->assertStatus(422);
});

test('the emergency card shows safety data only and is audited with the subject', function () {
    $user = hrapiUser(AccessLevel::View);
    $person = hrapiPerson($user, ['blood_type' => 'A+'], AccessLevel::View);
    MedicalAllergy::factory()->forSubject($person)->create(['substance' => 'Penicillin']);
    MedicalVisit::factory()->forSubject($person)->create(['diagnosis' => 'ZxDiagnosis']);

    $r = $this->getJson("/api/v1/health/people/{$person->id}/emergency-card", hrapiHeaders($user, false))->assertOk();

    expect($r->json('person.blood_type'))->toBe('A+')->and($r->json('allergies.0.substance'))->toBe('Penicillin')
        ->and($r->getContent())->not->toContain('ZxDiagnosis')
        ->and(AuditEntry::where('event', 'medical_exported')->where('meta->subject', $person->id)->exists())->toBeTrue();
});

test('a member creates, updates, verifies and deletes records exactly as the web does', function () {
    $user = hrapiUser();
    $person = hrapiPerson($user);
    $h = hrapiHeaders($user);

    $visit = $this->postJson("/api/v1/health/people/{$person->id}/visits", ['visited_on' => '2026-01-10', 'specialty_key' => 'cardiology', 'doctor' => 'Dr API'], $h)
        ->assertCreated()->assertJsonPath('doctor', 'Dr API')->assertJsonPath('kind', 'visit')->json();
    $this->patchJson("/api/v1/health/people/{$person->id}/visits/{$visit['id']}", ['visited_on' => '2026-01-11', 'specialty_key' => 'cardiology', 'notes' => 'n'], $h)
        ->assertOk()->assertJsonPath('visited_on', '2026-01-11')->assertJsonPath('notes', 'n');
    // The web rules apply: a missing required field and a future date are 422 with message keys, no values.
    $bad = $this->postJson("/api/v1/health/people/{$person->id}/visits", ['visited_on' => '2999-01-01', 'specialty_key' => 'cardiology'], $h)->assertStatus(422);
    expect($bad->json('error.errors'))->toContain('visited_on.visit.err_date');

    $allergy = $this->postJson("/api/v1/health/people/{$person->id}/allergies", ['substance' => 'Cats', 'severity' => 'severe'], $h)->assertCreated()->json();
    $this->patchJson("/api/v1/health/people/{$person->id}/allergies/{$allergy['id']}", ['substance' => 'Dogs', 'severity' => 'mild'], $h)->assertOk()->assertJsonPath('substance', 'Dogs');

    $med = $this->postJson("/api/v1/health/people/{$person->id}/medications", ['name' => 'Ibuprofen', 'dose' => '200mg'], $h)->assertCreated()->assertJsonPath('ongoing', true)->json();
    $this->patchJson("/api/v1/health/people/{$person->id}/medications/{$med['id']}", ['name' => 'Ibuprofen', 'ended_on' => '2026-01-01', 'started_on' => '2025-12-01'], $h)->assertOk();

    $vac = $this->postJson("/api/v1/health/people/{$person->id}/vaccinations", ['vaccine' => 'MMR', 'given_on' => '2025-01-01', 'next_due_on' => '2027-01-01'], $h)->assertCreated()->json();
    expect(Str::isUuid($vac['id']))->toBeTrue();
    $this->postJson("/api/v1/health/people/{$person->id}/vaccinations/{$vac['id']}/given", ['given_on' => '2026-02-02'], $h)->assertOk()->assertJsonPath('data.0.given_on', '2026-02-02')->assertJsonCount(2, 'data');
    $this->patchJson("/api/v1/health/people/{$person->id}/vaccinations/{$vac['id']}", ['vaccine' => 'MMR 2', 'given_on' => '2026-02-02'], $h)->assertOk()->assertJsonPath('vaccine', 'MMR 2');

    // Verification: an AI-sourced record becomes verified, a manual one is answered as it is.
    $ai = MedicalVisit::factory()->forSubject($person)->create(['source' => 'ai', 'verified_at' => null]);
    $this->getJson("/api/v1/health/people/{$person->id}", $h)->assertOk()->assertJsonFragment(['id' => $ai->id, 'provenance' => ['source' => 'ai', 'verification' => 'unverified']]);
    $this->postJson("/api/v1/health/people/{$person->id}/visits/{$ai->id}/verify", [], $h)->assertOk()->assertJsonPath('provenance.verification', 'verified');
    $this->postJson("/api/v1/health/people/{$person->id}/visits/{$visit['id']}/verify", [], $h)->assertOk()->assertJsonPath('provenance.verification', 'manual');
    $aiAllergy = MedicalAllergy::factory()->forSubject($person)->create(['source' => 'ai', 'verified_at' => null]);
    $this->postJson("/api/v1/health/people/{$person->id}/allergies/{$aiAllergy->id}/verify", [], $h)->assertOk()->assertJsonPath('provenance.verification', 'verified');
    $aiMed = MedicalMedication::factory()->forSubject($person)->create(['source' => 'ai', 'verified_at' => null]);
    $this->postJson("/api/v1/health/people/{$person->id}/medications/{$aiMed->id}/verify", [], $h)->assertOk()->assertJsonPath('provenance.verification', 'verified');
    $aiVac = MedicalVaccination::factory()->forSubject($person)->create(['source' => 'ai', 'verified_at' => null]);
    $this->postJson("/api/v1/health/people/{$person->id}/vaccinations/{$aiVac->public_id}/verify", [], $h)->assertOk()->assertJsonPath('provenance.verification', 'verified');

    // Delete needs the delete grant; a young record is deleted for good.
    $this->deleteJson("/api/v1/health/people/{$person->id}/visits/{$visit['id']}", [], $h)->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    hrapiNext();
    $d = hrapiHeaders($user, true, true);
    $this->deleteJson("/api/v1/health/people/{$person->id}/visits/{$visit['id']}", [], $d)->assertOk()->assertJsonPath('outcome', 'deleted');
    expect(MedicalVisit::find($visit['id']))->toBeNull();
    foreach (['allergies' => $allergy['id'], 'medications' => $med['id'], 'vaccinations' => $vac['id']] as $segment => $id) {
        hrapiNext();
        $this->deleteJson("/api/v1/health/people/{$person->id}/{$segment}/{$id}", [], hrapiHeaders($user, true, true))->assertOk();
    }
});

test('an old record is archived by delete and comes back through restore; people too', function () {
    $user = hrapiUser();
    $person = hrapiPerson($user, ['created_at' => now()->subDays(30)]);
    $visit = MedicalVisit::factory()->forSubject($person)->create(['created_at' => now()->subDays(30)]);
    $h = hrapiHeaders($user, true, true);

    $this->deleteJson("/api/v1/health/people/{$person->id}/visits/{$visit->id}", [], $h)->assertOk()->assertJsonPath('outcome', 'archived');
    $card = $this->getJson("/api/v1/health/people/{$person->id}", $h)->assertOk();
    expect($card->json('visits'))->toBe([])->and($card->json('archive.0.type'))->toBe('visit')->and($card->json('archive.0.id'))->toBe($visit->id);

    $this->postJson("/api/v1/health/people/{$person->id}/archive/{$visit->id}/restore", ['type' => 'nonsense'], $h)->assertStatus(422);
    $this->postJson("/api/v1/health/people/{$person->id}/archive/{$visit->id}/restore", ['type' => 'visit'], $h)->assertOk();
    expect($this->getJson("/api/v1/health/people/{$person->id}", $h)->json('visits'))->toHaveCount(1);

    $this->deleteJson("/api/v1/health/people/{$person->id}", [], $h)->assertOk()->assertJsonPath('outcome', 'archived');
    expect(collect($this->getJson('/api/v1/health/people', $h)->json('archived'))->pluck('id')->all())->toBe([$person->id]);
    $this->getJson("/api/v1/health/people/{$person->id}", $h)->assertNotFound();
    $this->postJson("/api/v1/health/people/{$person->id}/restore", [], $h)->assertOk()->assertJsonPath('person.id', $person->id);
    $this->getJson("/api/v1/health/people/{$person->id}", $h)->assertOk();
});

test('a person is created and updated; the creator can change it', function () {
    $user = hrapiUser();
    $h = hrapiHeaders($user);

    $created = $this->postJson('/api/v1/health/people', ['name' => 'New Nora', 'birth_date' => '2020-05-05', 'blood_type' => 'O+', 'contacts' => [['name' => 'Mum', 'phone' => '+421 900 000 000']]], $h)
        ->assertCreated()->assertJsonPath('person.name', 'New Nora')->assertJsonPath('person.can_edit', true)->assertJsonPath('person.contacts.0.name', 'Mum')->json('person');
    $this->patchJson("/api/v1/health/people/{$created['id']}", ['name' => 'Nora Renamed'], $h)->assertOk()->assertJsonPath('person.name', 'Nora Renamed')->assertJsonPath('person.blood_type', 'O+');
    $this->postJson('/api/v1/health/people', ['name' => ''], $h)->assertStatus(422);
    $this->postJson('/api/v1/health/people', ['name' => 'X', 'contacts' => [['name' => 'M', 'phone' => 'abc']]], $h)->assertStatus(422);
});

test('the parent preset has no health access: health scopes alone give 403 forbidden; a view-only member cannot write', function () {
    $parent = User::factory()->withPreset(Preset::Parent)->create();
    $this->getJson('/api/v1/health/people', hrapiHeaders($parent))->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    hrapiNext();
    $this->postJson('/api/v1/health/people', ['name' => 'X'], hrapiHeaders($parent))->assertForbidden()->assertJsonPath('error.code', 'forbidden');

    hrapiNext();
    $viewer = hrapiUser(AccessLevel::View);
    $person = hrapiPerson($viewer, [], AccessLevel::View);
    $this->getJson("/api/v1/health/people/{$person->id}", hrapiHeaders($viewer))->assertOk();
    hrapiNext();
    $this->postJson("/api/v1/health/people/{$person->id}/allergies", ['substance' => 'X', 'severity' => 'mild'], hrapiHeaders($viewer))->assertForbidden()->assertJsonPath('error.code', 'forbidden');
});

test('a member who may only view one person cannot change it even with Edit on the module: 404 like a hidden one', function () {
    $user = hrapiUser();
    $person = hrapiPerson($user, [], AccessLevel::View);
    $h = hrapiHeaders($user);
    $a = $this->postJson("/api/v1/health/people/{$person->id}/allergies", ['substance' => 'X', 'severity' => 'mild'], $h)->assertNotFound();
    $b = $this->postJson('/api/v1/health/people/'.Str::uuid7().'/allergies', ['substance' => 'X', 'severity' => 'mild'], $h)->assertNotFound();
    expect($a->json())->toEqual($b->json());
});

test('tokens with only other module scopes are refused on every health capability', function () {
    $user = hrapiUser();
    $person = hrapiPerson($user);
    $h = ApiActor::headers($user, ['finance:read', 'finance:write', 'todo:read', 'todo:write', 'delete']);
    $cap = collect(app(CapabilityRegistry::class)->all())->filter(fn ($c) => $c->module?->value === 'health');

    expect($cap)->toHaveCount(56); // 26 records (17-16, 17-29) + 20 documents and AI (17-17) + 10 upload batch (17-27, 17-34)
    foreach ($cap as $c) {
        hrapiNext();
        $uri = str_replace('{page}', '1', $c->uri);
        $uri = preg_replace('/\{[a-z_]+\}/', (string) Str::uuid7(), $uri);
        $uri = str_replace('{person}', $person->id, $uri);
        $r = $this->json($c->method, '/api/v1/'.$uri, [], $h);
        expect($r->getStatusCode())->toBe(403, $c->name)->and($r->json('error.code'))->toBe('insufficient_scope', $c->name);
    }
});

test('a hidden person and its record ids answer 404 identical to unknown ids on every id capability', function () {
    $user = hrapiUser();
    $other = hrapiUser();
    $hidden = hrapiPerson($other);
    $visit = MedicalVisit::factory()->forSubject($hidden)->create();
    $own = hrapiPerson($user);
    $ownVisit = MedicalVisit::factory()->forSubject($own)->create();
    $send = function (string $method, string $url, array $body = []) use ($user) {
        hrapiNext();
        $r = $this->json($method, $url, $body, hrapiHeaders($user, true, true));

        return $r->getStatusCode()."\n".$r->getContent();
    };
    $uuid = fn () => (string) Str::uuid7();
    $body = ['visited_on' => '2026-01-10', 'specialty_key' => 'cardiology'];

    $cases = [
        ['GET', '/people/%s'], ['GET', '/people/%s/emergency-card'], ['PATCH', '/people/%s', ['name' => 'X']], ['DELETE', '/people/%s'],
        ['POST', '/people/%s/restore'], ['POST', '/people/%s/visits', $body], ['PATCH', '/people/%s/visits/'.$uuid(), $body],
        ['DELETE', '/people/%s/visits/'.$uuid()], ['POST', '/people/%s/allergies', ['substance' => 'X', 'severity' => 'mild']],
        ['POST', '/people/%s/medications', ['name' => 'X']], ['POST', '/people/%s/vaccinations', ['vaccine' => 'X', 'given_on' => '2026-01-01']],
        ['POST', '/people/%s/vaccinations/'.$uuid().'/given', ['given_on' => '2026-01-01']], ['POST', '/people/%s/visits/'.$uuid().'/verify'],
        ['POST', '/people/%s/archive/'.$uuid().'/restore', ['type' => 'visit']],
    ];
    foreach ($cases as $case) {
        [$method, $path] = $case;
        $payload = $case[2] ?? [];
        $hiddenResponse = $send($method, '/api/v1/health'.sprintf($path, $hidden->id), $payload);
        $randomResponse = $send($method, '/api/v1/health'.sprintf($path, $uuid()), $payload);
        expect($hiddenResponse)->toBe($randomResponse, "$method $path")->and($hiddenResponse)->toStartWith("404\n");
    }

    // A hidden record id inside a visible person is the same 404 as an unknown one.
    foreach ([['PATCH', $body], ['DELETE', []], ['POST', []]] as [$method, $payload]) {
        $suffix = $method === 'POST' ? '/verify' : '';
        $a = $send($method, "/api/v1/health/people/{$own->id}/visits/{$visit->id}{$suffix}", $payload);
        $b = $send($method, "/api/v1/health/people/{$own->id}/visits/".$uuid().$suffix, $payload);
        expect($a)->toBe($b)->and($a)->toStartWith("404\n");
    }
    expect(MedicalVisit::find($visit->id))->not->toBeNull()->and(MedicalVisit::find($ownVisit->id))->not->toBeNull();
});

test('every health call leaves an api_call audit row with the subject id and no payload', function () {
    $user = hrapiUser();
    $person = hrapiPerson($user);
    $h = hrapiHeaders($user);

    $created = $this->postJson("/api/v1/health/people/{$person->id}/allergies", ['substance' => 'ZxAuditMarker', 'reaction' => 'ZxAuditReaction', 'severity' => 'mild'], $h)->assertCreated()->json();
    hrapiNext();
    $this->getJson("/api/v1/health/people/{$person->id}", $h)->assertOk();

    $rows = AuditEntry::where('event', 'api_call')->where('module', 'health')->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->meta['capability'])->toBe('health_create_allergy')->and($rows[0]->meta['subject'])->toBe($person->id)
        ->and($rows[1]->meta['capability'])->toBe('health_get_person')->and($rows[1]->meta['subject'])->toBe($person->id);
    foreach (AuditEntry::all() as $row) {
        expect(json_encode($row->meta))->not->toContain('ZxAudit');
    }
    expect($created['substance'])->toBe('ZxAuditMarker');
});

test('health uses the sensitive limit and the sensitive kill switch', function () {
    $user = hrapiUser();
    $h = hrapiHeaders($user, false);
    for ($i = 1; $i <= 60; $i++) {
        $this->getJson('/api/v1/health/people', $h)->assertOk();
    }
    $limited = $this->getJson('/api/v1/health/people', $h);
    expect($limited->status())->toBe(429);

    hrapiNext();
    app('cache')->store()->flush();
    $admin = User::factory()->admin()->create();
    app(ApiAccess::class)->set($admin, ApiAccessMode::SensitiveOff);
    hrapiNext();
    $this->getJson('/api/v1/health/people', hrapiHeaders($user, false))->assertForbidden()->assertJsonPath('error.code', 'api_sensitive_disabled');
    hrapiNext();
    $this->getJson('/api/v1/todo/tasks', ApiActor::headers($user, ['todo:read']))->assertOk();
});

test('the health records parity list has nothing pending and every covered route is a capability', function () {
    $covered = ApiParity::covered();
    $registry = collect(app(CapabilityRegistry::class)->all())->filter(fn ($c) => $c->module?->value === 'health');
    $routes = ['health.index', 'health.people.show', 'health.people.store', 'health.people.update', 'health.people.destroy', 'health.people.restore',
        'health.archive.restore', 'health.emergency.show', 'health.vaccinations.given', 'health.visits.verify', 'health.medications.verify',
        'health.allergies.verify', 'health.vaccinations.verify'];

    expect(array_keys(require base_path('app/Api/Parity/health-records.php')))->toBe(['excluded'])
        ->and(array_diff($routes, $covered))->toBe([])
        ->and($registry->filter(fn ($c) => ! in_array($c->name, array_map(fn ($x) => $x->name, HealthDocumentCapabilities::all()), true)))->toHaveCount(26);
});
