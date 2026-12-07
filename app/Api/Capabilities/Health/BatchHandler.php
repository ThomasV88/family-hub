<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\CapabilityHandler;
use App\Medical\Queries\UploadBatchQuery;
use App\Medical\Viewer;
use App\Models\MedicalSubject;
use App\Models\User;

/**
 * Shared lookups of the upload-batch handlers. The person is looked up at Edit before anything is validated, and a batch
 * that is hidden, another person's, malformed or unknown is the same 404 as an unknown person (never the web's 403).
 */
abstract class BatchHandler implements CapabilityHandler
{
    public function __construct(protected readonly HealthView $view, protected readonly UploadBatchQuery $batches) {}

    /** @return array{0: Viewer, 1: MedicalSubject} */
    protected function person(User $user, array $input): array
    {
        $viewer = $this->view->viewer($user);

        return [$viewer, $this->view->subject($viewer, (string) $input['person'], AccessLevel::Edit)];
    }
}
