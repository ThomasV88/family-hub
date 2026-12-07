<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\Resources\Health\UploadBatchResource;
use App\Models\User;

/** The polling payload of a batch: counts and items. */
class GetUploadBatchStatus extends BatchHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $payload = $this->batches->status($viewer, $subject, (string) $input['batch']) ?? abort(404);

        return UploadBatchResource::status($payload);
    }
}
