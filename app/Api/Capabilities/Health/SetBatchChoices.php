<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Models\User;

/** Stores the approve/reject choices of one item (an allowlist of keys and fields is applied by the query layer). */
class SetBatchChoices extends BatchHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $r = $this->batches->saveChoices($viewer, $subject, (string) $input['batch'], (string) $input['item'], (array) $input['choices']) ?? abort(404);
        if ($r['result'] === 'not_ready') {
            throw new ApiDenied('conflict', [], ['not_ready']);
        }

        return ['choices' => (object) $r['choices']];
    }
}
