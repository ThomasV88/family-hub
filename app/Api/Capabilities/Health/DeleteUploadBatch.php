<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Models\User;

/** Deletes the whole batch with its unfinished documents. Answers the number of documents removed. */
class DeleteUploadBatch extends BatchHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $removed = $this->batches->delete($viewer, $subject, (string) $input['batch'], $user) ?? abort(404);

        return ['removed' => $removed];
    }
}
