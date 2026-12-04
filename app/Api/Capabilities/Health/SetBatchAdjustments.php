<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Models\User;

/** Stores the brightness, contrast and black-and-white choice of one item's AI copy. The file itself is untouched. */
class SetBatchAdjustments extends BatchHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $values = ['brightness' => $input['brightness'], 'contrast' => $input['contrast'], 'bw' => $input['bw']];
        $r = $this->batches->saveAdjustments($viewer, $subject, (string) $input['batch'], (string) $input['item'], $values) ?? abort(404);

        return ['adjustments' => $r];
    }
}
