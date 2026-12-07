<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Medical\Queries\AiRunQuery;
use App\Medical\Queries\DocumentQuery;
use App\Models\User;

/** Cancels a queued or waiting run at once and asks a running one to stop. Answers the status the run has now. */
class CancelAiRun extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, private readonly AiRunQuery $runs)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input, AccessLevel::Edit);

        return $this->runs->cancel($viewer, $subject, (string) $input['extraction']) ?? abort(404);
    }
}
