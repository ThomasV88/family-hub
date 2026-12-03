<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Medical\Queries\DocumentQuery;
use App\Medical\Queries\ExportQuery;
use App\Models\User;

/** What an export of a person can be filtered by: the specialties that have visits and whether unverified records exist. Exports need the right to change the person. */
class GetExport extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, private readonly ExportQuery $exports)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input, AccessLevel::Edit);

        return [
            'person' => ['id' => (string) $subject->getKey(), 'name' => (string) $subject->name],
            'specialties_with_visits' => $this->exports->specialtiesWithVisits($viewer, $subject),
            'has_unverified' => $this->exports->hasUnverified($viewer, $subject),
        ];
    }
}
