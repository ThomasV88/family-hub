<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;

/** The emergency card: safety data only (allergies, medications taken today, blood type, contacts). No notes, diagnoses or visits. */
final class EmergencyCardResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['person' => 'object', 'allergies' => 'array', 'medications' => 'array', 'contacts' => 'array', 'printed_on' => 'string'];
    }

    /**
     * @param  array<string, mixed>  $card  App\Medical\EmergencyCard::props()
     * @return array<string, mixed>
     */
    public static function make(array $card): array
    {
        return [
            'person' => [
                'id' => $card['person']['id'],
                'name' => $card['person']['name'],
                'age_years' => $card['person']['ageYears'],
                'birth_date' => $card['person']['birthDate'],
                'blood_type' => $card['person']['bloodType'],
            ],
            'allergies' => array_map(fn (array $a) => ['substance' => $a['substance'], 'reaction' => $a['reaction'], 'severity' => $a['severity']], $card['allergies']),
            'medications' => array_map(fn (array $m) => ['name' => $m['name'], 'dose' => $m['dose'], 'schedule' => $m['schedule']], $card['medications']),
            'contacts' => array_map(fn (array $c) => ['name' => $c['name'], 'relation' => $c['relation'], 'phone' => $c['phone']], $card['contacts']),
            'printed_on' => $card['printedOn'],
        ];
    }
}
