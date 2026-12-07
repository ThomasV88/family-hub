<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\Capability;
use App\Api\CapabilityHandler;
use App\Api\CapabilityList;
use App\Api\Pagination;
use App\Api\Resources\Health\EmergencyCardResource;
use App\Api\Resources\Health\PersonResource;
use App\Api\Resources\Health\RecordResource;

/**
 * Health records (plan 17-16): sensitive module, every capability uses the `sensitive` throttle and needs explicit
 * health scopes. Visibility is the web's: a person the holder may not see, and every record of that person, is a 404
 * identical to an unknown id on every capability (the web answers 403). Input rules here are shape checks only; the
 * real rules (required fields, dates, enums, contacts) run through the web FormRequests (HealthForm). Audit rows carry
 * the person as `subject` and the record as `record`, never a payload.
 */
final class HealthRecordCapabilities implements CapabilityList
{
    /** @return list<Capability> */
    public static function all(): array
    {
        $text = fn (int $max): array => ['sometimes', 'nullable', 'string', 'max:'.$max];
        $date = ['sometimes', 'nullable', 'string', 'size:10'];

        $fields = [
            'visit' => [
                'visited_on' => ['sometimes', 'string', 'size:10'],
                'doctor' => $text(120),
                'specialty_key' => ['sometimes', 'string', 'max:40'],
                'specialty_other' => $text(80),
                'diagnosis' => $text(2000),
                'notes' => $text(4000),
            ],
            'allergy' => [
                'substance' => ['sometimes', 'string', 'max:120'],
                'reaction' => $text(200),
                'severity' => ['sometimes', 'string', 'in:mild,moderate,severe'],
            ],
            'medication' => [
                'name' => ['sometimes', 'string', 'max:120'],
                'dose' => $text(120),
                'schedule' => $text(160),
                'started_on' => $date,
                'ended_on' => $date,
                'notes' => $text(1000),
            ],
            'vaccination' => [
                'vaccine' => ['sometimes', 'string', 'max:120'],
                'given_on' => ['sometimes', 'string', 'size:10'],
                'next_due_on' => $date,
                'notes' => $text(500),
            ],
        ];
        $profile = [
            'name' => ['sometimes', 'string', 'max:120'],
            'birth_date' => $date,
            'sex' => ['sometimes', 'nullable', 'string', 'in:female,male,unspecified'],
            'blood_type' => ['sometimes', 'nullable', 'string', 'max:3'],
            'notes' => $text(2000),
            'contacts' => ['sometimes', 'nullable', 'array', 'max:20'],
        ];

        $read = fn (string $name, string $uri, string $description, string $handler, string $resource, array $covers, array $rules = [], array $params = [], array $auditIds = []): Capability => new Capability(
            name: $name,
            module: Module::Health,
            method: 'GET',
            uri: $uri,
            scopes: ['health:read'],
            level: AccessLevel::View,
            handler: $handler,
            description: $description,
            rules: $rules,
            params: $params,
            resource: $resource,
            covers: $covers,
            readOnly: true,
            throttle: 'sensitive',
            auditIds: $auditIds,
        );
        $write = fn (string $name, string $method, string $uri, string $description, string $handler, string $resource, array $covers, array $rules, array $params, array $auditIds, bool $destructive = false, int $status = 200): Capability => new Capability(
            name: $name,
            module: Module::Health,
            method: $method,
            uri: $uri,
            scopes: ['health:write'],
            level: AccessLevel::Edit,
            handler: $handler,
            description: $description,
            rules: $rules,
            params: $params,
            resource: $resource === '' ? null : $resource,
            covers: $covers,
            destructive: $destructive,
            throttle: 'sensitive',
            successStatus: $status,
            auditIds: $auditIds,
        );

        $person = ['person' => 'uuid'];
        $subject = ['person' => 'subject'];
        $pageRules = Pagination::rules();

        $caps = [
            $read('health_list_people', 'health/people', 'List the health people the holder may see (own record plus people shared with them), id and name, paged. Archived people are listed separately for members who can change records.', ListPeople::class, PersonResource::class, ['health.index'], $pageRules),
            $read('health_get_person', 'health/people/{person}', 'One person with visits, allergies, medications, vaccinations and the archive as the web person page shows them. section picks one group to page; otherwise each group is cut to limit and has_more says which are longer.', GetPerson::class, PersonResource::class, ['health.people.show'], $pageRules + ['section' => ['sometimes', 'string', 'in:visits,allergies,medications,vaccinations']], $person, $subject),
            $write('health_create_person', 'POST', 'health/people', 'Add a person: name (required), birth_date (YYYY-MM-DD), sex, blood_type, notes and up to 20 contacts (name, relation, phone). The creator becomes a member who can change it.', CreatePerson::class, PersonResource::class, ['health.people.store'], $profile, [], [], false, 201),
            $write('health_update_person', 'PATCH', 'health/people/{person}', 'Change a person; name is required as in the web form, other fields stay when not sent, contacts are replaced when sent. A person the holder may not change answers 404.', UpdatePerson::class, PersonResource::class, ['health.people.update'], $profile, $person, $subject),
            $write('health_delete_person', 'DELETE', 'health/people/{person}', 'Delete a person inside the delete window, otherwise archive them with everything below. Answers outcome deleted or archived. Needs the delete grant on the token.', DeletePerson::class, '', ['health.people.destroy'], [], $person, $subject, true),
            $write('health_restore_person', 'POST', 'health/people/{person}/restore', 'Restore an archived person.', RestorePerson::class, PersonResource::class, ['health.people.restore'], [], $person, $subject),
            $write('health_restore_record', 'POST', 'health/people/{person}/archive/{record}/restore', 'Restore an archived record of a person; type (visit, medication, allergy, vaccination, document) names the kind of the record id.', RestoreRecord::class, '', ['health.archive.restore'], ['type' => ['required', 'string', 'in:visit,medication,allergy,vaccination,document']], $person + ['record' => 'uuid'], $subject + ['record' => 'record']),
            $write('health_set_ai_consent', 'PATCH', 'health/people/{person}/ai-consent', 'SENSITIVE consent action: turns the per-person AI setting on or off (value) for a person the holder may change. Audited as a consent event; an agent fed untrusted content could be tricked into calling it (prompt-injection risk). Other people answer 404.', SetAiConsent::class, '', ['health.people.ai_consent.update'], ['value' => ['required', 'boolean']], $person, $subject),
        ];

        $names = ['visit' => 'visit', 'allergy' => 'allergy', 'medication' => 'medication', 'vaccination' => 'vaccination'];
        $plural = ['visit' => 'visits', 'allergy' => 'allergies', 'medication' => 'medications', 'vaccination' => 'vaccinations'];
        $handlers = ['visit' => 'Visit', 'allergy' => 'Allergy', 'medication' => 'Medication', 'vaccination' => 'Vaccination'];
        $what = [
            'visit' => 'a visit: visited_on (YYYY-MM-DD, not in the future), specialty_key (required), specialty_other (when specialty_key is other), doctor, diagnosis, notes',
            'allergy' => 'an allergy: substance and severity (mild, moderate, severe) are required, reaction is optional',
            'medication' => 'a medication: name is required; dose, schedule, started_on, ended_on and notes are optional',
            'vaccination' => 'a vaccination: vaccine and given_on (not in the future) are required; next_due_on and notes are optional',
        ];

        foreach ($names as $kind => $singular) {
            $h = $handlers[$kind];
            $uri = 'health/people/{person}/'.$plural[$kind];
            $one = $uri.'/{'.$kind.'}';
            $params = $person + [$kind => 'uuid'];
            $audit = $subject + [$kind => 'record'];
            $caps[] = $write("health_create_{$kind}", 'POST', $uri, 'Record '.$what[$kind].'. Answers the new record.', self::handler("Create{$h}"), RecordResource::class, ["health.{$plural[$kind]}.store"], $fields[$kind], $person, $subject, false, 201);
            $caps[] = $write("health_update_{$kind}", 'PATCH', $one, 'Change '.$what[$kind].'. The required fields are sent again as in the web form; other fields stay when not sent. A hidden or unknown record answers 404.', self::handler("Update{$h}"), RecordResource::class, ["health.{$plural[$kind]}.update"], $fields[$kind], $params, $audit);
            $caps[] = $write("health_delete_{$kind}", 'DELETE', $one, 'Delete the record inside the delete window, otherwise archive it. Answers outcome deleted or archived. Needs the delete grant on the token.', self::handler("Delete{$h}"), '', ["health.{$plural[$kind]}.destroy"], [], $params, $audit, true);
        }

        $caps[] = $write('health_mark_vaccination_given', 'POST', 'health/people/{person}/vaccinations/{vaccination}/given', 'Mark a planned vaccination as given: given_on (YYYY-MM-DD, not in the future) is required, next_due_on is optional. Records the new dose and clears the old due date; answers the person\'s vaccinations.', GiveVaccination::class, RecordResource::class, ['health.vaccinations.given'], ['given_on' => ['sometimes', 'string', 'size:10'], 'next_due_on' => $date], $person + ['vaccination' => 'uuid'], $subject + ['vaccination' => 'record']);
        foreach ($names as $kind => $singular) {
            $h = $handlers[$kind];
            $caps[] = $write("health_verify_{$kind}", 'POST', 'health/people/{person}/'.$plural[$kind].'/{'.$kind.'}/verify', 'Mark an AI-extracted '.$kind.' as verified. A record that needs no verification is answered as it is.', self::handler("Verify{$h}"), RecordResource::class, ["health.{$plural[$kind]}.verify"], [], $person + [$kind => 'uuid'], $subject + [$kind => 'record']);
        }
        $caps[] = $read('health_get_emergency_card', 'health/people/{person}/emergency-card', 'The emergency card of a person: blood type, all allergies, medications taken today and emergency contacts. Safety data only; every read is audited.', GetEmergencyCard::class, EmergencyCardResource::class, ['health.emergency.show'], [], $person, $subject);

        return $caps;
    }

    /** @return class-string<CapabilityHandler> */
    private static function handler(string $class): string
    {
        return __NAMESPACE__.'\\'.$class;
    }
}
