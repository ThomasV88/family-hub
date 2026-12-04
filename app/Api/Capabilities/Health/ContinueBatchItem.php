<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Medical\Batches\BatchKicker;
use App\Medical\Queries\UploadBatchQuery;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Finishes one item: approved findings become records through the web accept path, rejected ones are decided, then the
 * batch is kicked (the next document may start AI work, the `ai` throttle). Invalid edited values are a 422 with nothing saved.
 */
class ContinueBatchItem extends BatchHandler
{
    public function __construct(HealthView $view, UploadBatchQuery $batches, private readonly BatchKicker $kicker)
    {
        parent::__construct($view, $batches);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $batch = (string) $input['batch'];
        try {
            $r = $this->batches->continue($viewer, $subject, $batch, (string) $input['item'], $user);
        } catch (ValidationException $e) {
            throw new ApiDenied('validation_failed', [], HealthForm::errorKeys($e->errors()));
        }
        $r ??= abort(404);
        if ($r['result'] === 'not_ready') {
            throw new ApiDenied('conflict', [], ['not_ready']);
        }
        $this->kicker->kick($batch);

        return ['result' => $r['result'], 'next_item_id' => $r['nextItemId'], 'approved' => $r['approved'], 'rejected' => $r['rejected']];
    }
}
