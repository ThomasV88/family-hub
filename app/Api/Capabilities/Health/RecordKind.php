<?php

namespace App\Api\Capabilities\Health;

use App\Http\Requests\Health\AllergyRequest;
use App\Http\Requests\Health\MedicationRequest;
use App\Http\Requests\Health\VaccinationRequest;
use App\Http\Requests\Health\VisitRequest;
use App\Medical\Queries\AllergyQuery;
use App\Medical\Queries\MedicationQuery;
use App\Medical\Queries\VaccinationQuery;
use App\Medical\Queries\VisitQuery;

/** The four record kinds of a health person: their query, web form request and route segment. */
final class RecordKind
{
    public const KINDS = ['visit', 'allergy', 'medication', 'vaccination'];

    /** @param  class-string  $query @param  class-string  $request */
    private function __construct(
        public readonly string $kind,
        public readonly string $segment,
        public readonly string $query,
        public readonly string $request,
    ) {}

    public static function of(string $kind): self
    {
        return match ($kind) {
            'visit' => new self('visit', 'visits', VisitQuery::class, VisitRequest::class),
            'allergy' => new self('allergy', 'allergies', AllergyQuery::class, AllergyRequest::class),
            'medication' => new self('medication', 'medications', MedicationQuery::class, MedicationRequest::class),
            'vaccination' => new self('vaccination', 'vaccinations', VaccinationQuery::class, VaccinationRequest::class),
        };
    }

    public function pattern(bool $withRecord): string
    {
        return 'health/people/{person}/'.$this->segment.($withRecord ? '/{'.$this->kind.'}' : '');
    }
}
