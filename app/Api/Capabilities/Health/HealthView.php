<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\Resources\Health\PersonResource;
use App\Api\Resources\Health\RecordResource;
use App\Medical\Queries\AllergyQuery;
use App\Medical\Queries\ContactQuery;
use App\Medical\Queries\MedicationQuery;
use App\Medical\Queries\SubjectQuery;
use App\Medical\Queries\VaccinationQuery;
use App\Medical\Queries\VisitQuery;
use App\Medical\Retention;
use App\Medical\Viewer;
use App\Models\MedicalAllergy;
use App\Models\MedicalContact;
use App\Models\MedicalMedication;
use App\Models\MedicalSubject;
use App\Models\MedicalVaccination;
use App\Models\MedicalVisit;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Shared bits of the health handlers: the viewer, the person lookup (a hidden, unknown, view-only-for-a-write or
 * malformed person is one and the same 404) and the web's own record shapes.
 */
class HealthView
{
    public function __construct(
        private readonly SubjectQuery $subjects,
        private readonly VisitQuery $visits,
        private readonly AllergyQuery $allergies,
        private readonly MedicationQuery $medications,
        private readonly VaccinationQuery $vaccinations,
        private readonly ContactQuery $contacts,
    ) {}

    public function viewer(User $user): Viewer
    {
        return Viewer::for($user);
    }

    public function subject(Viewer $viewer, string $id, AccessLevel $min = AccessLevel::View): MedicalSubject
    {
        $subject = $this->subjects->findVisible($viewer, $id, $min);
        abort_if($subject === null, 404);

        return $subject;
    }

    public function today(): string
    {
        return now((string) config('family.timezone'))->toDateString();
    }

    /** @return array<string, mixed> */
    public function person(Viewer $viewer, MedicalSubject $subject): array
    {
        $timezone = (string) config('family.timezone');
        $birth = $subject->birth_date?->format('Y-m-d');
        $age = $birth === null ? null : max(0, (int) Carbon::createFromFormat('Y-m-d', $birth, $timezone)->startOfDay()->diffInYears(now($timezone)->startOfDay(), true));

        return PersonResource::make(
            $subject,
            $this->contacts->forSubject($viewer, $subject)->map(fn (MedicalContact $c) => ['name' => $c->name, 'relation' => $c->relation, 'phone' => $c->phone])->values()->all(),
            $age,
            $this->subjects->levelFor($viewer, $subject) === AccessLevel::Edit,
            Retention::canDeletePermanently($subject->created_at),
        );
    }

    /** @return list<array<string, mixed>> */
    public function records(Viewer $viewer, MedicalSubject $subject, string $kind): array
    {
        $today = $this->today();

        return match ($kind) {
            'visit' => $this->visits->forSubject($viewer, $subject)->map(fn (MedicalVisit $v) => RecordResource::visit($v, Retention::canDeletePermanently($v->created_at)))->values()->all(),
            'allergy' => $this->allergies->forSubject($viewer, $subject)->map(fn (MedicalAllergy $a) => RecordResource::allergy($a, Retention::canDeletePermanently($a->created_at)))->values()->all(),
            'medication' => $this->medications->forSubject($viewer, $subject, $today)->map(fn (MedicalMedication $m) => RecordResource::medication($m, $today, Retention::canDeletePermanently($m->created_at)))->values()->all(),
            'vaccination' => $this->vaccinations->forSubject($viewer, $subject, $today)->map(fn (MedicalVaccination $v) => RecordResource::vaccination($v, Retention::canDeletePermanently($v->created_at)))->values()->all(),
        };
    }

    /** @return array<string, mixed>|null the record as the web list shows it, or null when it is not in the viewer's scope */
    public function record(Viewer $viewer, MedicalSubject $subject, string $kind, string $id): ?array
    {
        foreach ($this->records($viewer, $subject, $kind) as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }
}
