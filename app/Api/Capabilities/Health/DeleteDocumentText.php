<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Medical\Queries\DocumentQuery;
use App\Medical\Queries\DocumentTextStore;
use App\Models\User;

/** Removes the stored recognised text of a document (audited by the store). Nothing removed is a 404. */
class DeleteDocumentText extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, private readonly DocumentTextStore $texts)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input, AccessLevel::Edit);
        abort_unless($this->texts->removeAudited($viewer, (string) $subject->getKey(), (string) $input['document']), 404);

        return [];
    }
}
