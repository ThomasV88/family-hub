<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Medical\Batches\BatchKicker;
use App\Medical\Queries\UploadBatchQuery;
use App\Models\User;

/**
 * Asks for a fresh read of one item, which starts AI/OCR provider work (the `ai` throttle). The provider notice is a SENSITIVE
 * input (see NoticeInput): without an acknowledgement a member who has not given it gets a 409 notice_required. Hidden, foreign or unknown ids are the 404 of an unknown one.
 */
class RescanBatchItem extends BatchHandler
{
    private const REFUSALS = ['limit' => 'limit', 'done' => 'done', 'consent_off' => 'consent_off'];

    public function __construct(HealthView $view, UploadBatchQuery $batches, private readonly BatchKicker $kicker, private readonly NoticeInput $notice)
    {
        parent::__construct($view, $batches);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $batch = (string) $input['batch'];
        $r = $this->notice->run($user, $viewer, (string) $subject->getKey(), $input, fn (bool $ack, ?array $providers, bool $text) => $this->batches->requestRescan($viewer, $subject, $batch, (string) $input['item'], $user, $ack, $providers, $text)) ?? abort(404);
        if ($r['result'] === 'notice_required') {
            throw $this->notice->required($r['providers'] ?? null);
        }
        if ($r['result'] !== 'queued') {
            throw new ApiDenied('conflict', [], [self::REFUSALS[$r['result']] ?? 'unavailable']);
        }
        $this->kicker->kick($batch);

        return ['status' => 'queued'];
    }
}
