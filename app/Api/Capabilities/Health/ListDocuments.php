<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\Pagination;
use App\Api\Resources\Health\DocumentResource;
use App\Models\MedicalDocument;
use App\Models\User;

/** Document metadata of one person, newest first, paged. No file, no path, no text. */
class ListDocuments extends DocumentHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $rows = $this->documents->forSubject($viewer, $subject)->map(fn (MedicalDocument $d) => DocumentResource::make($d))->values()->all();

        return Pagination::slice($rows, $input['cursor'] ?? null, $input['limit'] ?? null);
    }
}
