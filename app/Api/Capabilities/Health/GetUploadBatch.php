<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\Resources\Health\UploadBatchResource;
use App\Models\User;

/** The batch with its items (ids, state, titles, counts) and the limits; no recognised text, no file paths. */
class GetUploadBatch extends BatchHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $props = $this->batches->page($viewer, $subject, (string) $input['batch']) ?? abort(404);

        return UploadBatchResource::page($props);
    }
}
