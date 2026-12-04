<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Medical\Batches\BatchKicker;
use App\Medical\Queries\UploadBatchQuery;
use App\Models\User;

/**
 * Asks for a fresh read of one item, which starts AI/OCR provider work (the `ai` throttle). A token never acknowledges the
 * provider notice for the member: a member who has not done so in the app gets a 409 notice_required (audited
 * acknowledgement inputs follow in plan 17-30). Hidden, foreign or unknown ids are the 404 of an unknown one.
 */
class RescanBatchItem extends BatchHandler
{
    private const REFUSALS = ['limit' => 'limit', 'done' => 'done', 'consent_off' => 'consent_off', 'notice_required' => 'notice_required'];

    public function __construct(HealthView $view, UploadBatchQuery $batches, private readonly BatchKicker $kicker)
    {
        parent::__construct($view, $batches);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $batch = (string) $input['batch'];
        $r = $this->batches->requestRescan($viewer, $subject, $batch, (string) $input['item'], $user, false, null, false) ?? abort(404);
        if ($r['result'] !== 'queued') {
            throw new ApiDenied('conflict', [], [self::REFUSALS[$r['result']] ?? 'unavailable']);
        }
        $this->kicker->kick($batch);

        return ['status' => 'queued'];
    }
}
