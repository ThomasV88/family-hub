<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Medical\Documents\MedicalDocumentStore;
use App\Medical\Queries\ArchiveQuery;
use App\Medical\Queries\DocumentQuery;
use App\Models\User;

/** Deletes a document inside the delete window, archives it after it (the files stay). Answers outcome deleted or archived. */
class DeleteDocument extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, private readonly ArchiveQuery $archive, private readonly MedicalDocumentStore $store)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->document($user, $input, AccessLevel::Edit);
        $result = $this->archive->remove($viewer, $subject, 'document', (string) $input['document']) ?? abort(404);
        // After the commit: a failed file removal leaves an orphan for the daily sweep, never a dangling row.
        $this->store->delete($result['paths']);

        return ['outcome' => $result['outcome']];
    }
}
