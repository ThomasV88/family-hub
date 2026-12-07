<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Medical\Batches\BatchKicker;
use App\Medical\Queries\UploadBatchQuery;
use App\Models\User;

/** Removes one unfinished document of the batch with its files, then kicks the batch. A finished item is a 409. */
class RemoveBatchItem extends BatchHandler
{
    public function __construct(HealthView $view, UploadBatchQuery $batches, private readonly BatchKicker $kicker)
    {
        parent::__construct($view, $batches);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $batch = (string) $input['batch'];
        $r = $this->batches->removeItem($viewer, $subject, $batch, (string) $input['item'], $user) ?? abort(404);
        if ($r === false) {
            throw new ApiDenied('conflict', [], ['done']);
        }
        $this->kicker->kick($batch);

        return [];
    }
}
