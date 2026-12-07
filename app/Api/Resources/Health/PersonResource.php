<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;

/** A health person as the web person page shows it. Free text (name, notes, contacts) is data, never interpreted. */
final class PersonResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'string', 'name' => 'string', 'birth_date' => 'string|null', 'age_years' => 'integer|null', 'sex' => 'string|null',
            'blood_type' => 'string|null', 'has_account' => 'boolean', 'ai_consent' => 'boolean', 'can_edit' => 'boolean',
            'permanent_delete' => 'boolean', 'notes' => 'string|null', 'contacts' => 'array',
        ];
    }

    /**
     * @param  list<array{name: ?string, relation: ?string, phone: ?string}>  $contacts
     * @return array<string, mixed>
     */
    public static function make(object $subject, array $contacts, ?int $age, bool $canEdit, bool $permanentDelete): array
    {
        return [
            'id' => (string) $subject->getKey(),
            'name' => $subject->name,
            'birth_date' => $subject->birth_date?->format('Y-m-d'),
            'age_years' => $age,
            'sex' => $subject->sex,
            'blood_type' => $subject->blood_type,
            'has_account' => $subject->user_id !== null,
            'ai_consent' => (bool) $subject->ai_consent,
            'can_edit' => $canEdit,
            'permanent_delete' => $permanentDelete,
            'notes' => $subject->notes,
            'contacts' => $contacts,
        ];
    }
}
