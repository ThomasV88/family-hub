<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Models\User;

/** Moves the batch cursor to an item of the batch. An item that is not the batch's answers 404. */
class SetBatchCurrent extends BatchHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $ok = $this->batches->setCurrent($viewer, $subject, (string) $input['batch'], (string) $input['item_id']);
        abort_unless($ok === true, 404);

        return [];
    }
}
