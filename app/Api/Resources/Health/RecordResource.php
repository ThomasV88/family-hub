<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;
use App\Medical\Provenance;

/**
 * One visit, allergy, medication or vaccination as the web person page shows it: common keys id, kind, provenance
 * (source and verification only, never who or when) and permanent_delete, plus the kind's own fields. No document
 * data, no file paths. Vaccination ids are the public uuid.
 */
final class RecordResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'string', 'kind' => 'string', 'provenance' => 'object', 'permanent_delete' => 'boolean',
            'visited_on' => 'string', 'doctor' => 'string|null', 'specialty_key' => 'string', 'specialty_other' => 'string|null', 'diagnosis' => 'string|null', 'notes' => 'string|null',
            'substance' => 'string', 'reaction' => 'string|null', 'severity' => 'string',
            'name' => 'string', 'dose' => 'string|null', 'schedule' => 'string|null', 'started_on' => 'string|null', 'ended_on' => 'string|null', 'ongoing' => 'boolean',
            'vaccine' => 'string', 'given_on' => 'string', 'next_due_on' => 'string|null', 'status' => 'string', 'due_in_days' => 'integer|null',
        ];
    }

    /** @return array<string, mixed> */
    public static function visit(object $v, bool $permanentDelete): array
    {
        return self::base((string) $v->getKey(), 'visit', $v, $permanentDelete) + [
            'visited_on' => $v->visited_on->format('Y-m-d'),
            'doctor' => $v->doctor,
            'specialty_key' => $v->specialty_key,
            'specialty_other' => $v->specialty_other,
            'diagnosis' => $v->diagnosis,
            'notes' => $v->notes,
        ];
    }

    /** @return array<string, mixed> */
    public static function allergy(object $a, bool $permanentDelete): array
    {
        return self::base((string) $a->getKey(), 'allergy', $a, $permanentDelete) + [
            'substance' => $a->substance,
            'reaction' => $a->reaction,
            'severity' => $a->severity,
        ];
    }

    /** @return array<string, mixed> */
    public static function medication(object $m, string $today, bool $permanentDelete): array
    {
        return self::base((string) $m->getKey(), 'medication', $m, $permanentDelete) + [
            'name' => $m->name,
            'dose' => $m->dose,
            'schedule' => $m->schedule,
            'started_on' => $m->started_on?->format('Y-m-d'),
            'ended_on' => $m->ended_on?->format('Y-m-d'),
            'notes' => $m->notes,
            'ongoing' => $m->ended_on === null || $m->ended_on->format('Y-m-d') >= $today,
        ];
    }

    /** @return array<string, mixed> */
    public static function vaccination(object $v, bool $permanentDelete): array
    {
        return self::base((string) $v->public_id, 'vaccination', $v, $permanentDelete) + [
            'vaccine' => $v->vaccine,
            'given_on' => $v->given_on->format('Y-m-d'),
            'next_due_on' => $v->next_due_on?->format('Y-m-d'),
            'notes' => $v->notes,
            'status' => (string) $v->getAttribute('status'),
            'due_in_days' => $v->getAttribute('dueInDays'),
        ];
    }

    /** @return array<string, mixed> */
    private static function base(string $id, string $kind, object $row, bool $permanentDelete): array
    {
        $p = Provenance::present($row);

        return [
            'id' => $id,
            'kind' => $kind,
            'provenance' => ['source' => $p['source'], 'verification' => $p['source'] === 'manual' ? 'manual' : $p['verification']],
            'permanent_delete' => $permanentDelete,
        ];
    }
}
