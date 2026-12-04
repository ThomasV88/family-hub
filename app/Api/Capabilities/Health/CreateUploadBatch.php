<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Models\User;

/**
 * Starts the person's upload batch, or answers the open one. A batch can start AI/OCR work, so every rule of the web
 * applies (consent, usable agent, the notice) and a token never acknowledges the notice for the member: a member who has
 * not done so in the app gets a 409 notice_required (audited consent inputs follow in plan 17-30).
 */
class CreateUploadBatch extends BatchHandler
{
    private const REFUSALS = ['consent_off' => 'consent_off', 'unavailable' => 'unavailable', 'notice_required' => 'notice_required'];

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $r = $this->batches->create($viewer, $subject, $user, false, null, false);
        abort_if($r['result'] === 'denied', 404);

        if ($r['result'] === 'created') {
            return ['batch_id' => $r['batchId']];
        }
        if ($r['result'] === 'exists') {
            return ['batch_id' => $r['batchId'], 'existing' => true];
        }

        throw new ApiDenied('conflict', [], [self::REFUSALS[$r['result']] ?? 'unavailable']);
    }
}
