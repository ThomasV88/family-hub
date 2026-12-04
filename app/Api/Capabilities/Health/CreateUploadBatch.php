<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Medical\Queries\UploadBatchQuery;
use App\Models\User;

/**
 * Starts the person's upload batch, or answers the open one. A batch can start AI/OCR work, so every rule of the web
 * applies (consent, usable agent, the notice) The notice is a SENSITIVE input (see NoticeInput): without an acknowledgement a member who has not given it
 * gets a 409 notice_required with the providers and the text statement flag.
 */
class CreateUploadBatch extends BatchHandler
{
    private const REFUSALS = ['consent_off' => 'consent_off', 'unavailable' => 'unavailable'];

    public function __construct(HealthView $view, UploadBatchQuery $batches, private readonly NoticeInput $notice)
    {
        parent::__construct($view, $batches);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input);
        $r = $this->notice->run($user, $viewer, (string) $subject->getKey(), $input, fn (bool $ack, ?array $providers, bool $text) => $this->batches->create($viewer, $subject, $user, $ack, $providers, $text));
        abort_if($r['result'] === 'denied', 404);
        if ($r['result'] === 'notice_required') {
            throw $this->notice->required($r['providers'] ?? null);
        }

        if ($r['result'] === 'created') {
            return ['batch_id' => $r['batchId']];
        }
        if ($r['result'] === 'exists') {
            return ['batch_id' => $r['batchId'], 'existing' => true];
        }

        throw new ApiDenied('conflict', [], [self::REFUSALS[$r['result']] ?? 'unavailable']);
    }
}
