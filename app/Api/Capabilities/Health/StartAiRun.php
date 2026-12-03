<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Medical\Ai\RunExtractionJob;
use App\Medical\Queries\AiJobQuery;
use App\Medical\Queries\AiRunQuery;
use App\Medical\Queries\DocumentQuery;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Throwable;

/**
 * Queues one AI extraction for a document of a person the holder may change, inside the per-token AI limit (the `ai`
 * throttle) and every rule of the web: the person's AI consent given in the app, a usable agent, no active run, the
 * per-user and global caps and the cool-down. The notice that a document leaves the server can only be acknowledged in
 * the app (a token never acknowledges it for the member), so a member who has not done so gets a 409 notice_required.
 */
class StartAiRun extends DocumentHandler
{
    private const REFUSALS = ['consent_off' => 'consent_off', 'unavailable' => 'unavailable', 'unsupported' => 'unsupported', 'notice_required' => 'notice_required', 'active' => 'active', 'busy' => 'busy'];

    public function __construct(HealthView $view, DocumentQuery $documents, private readonly AiRunQuery $runs, private readonly AiJobQuery $jobs)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject, $document] = $this->document($user, $input, AccessLevel::Edit);
        $result = $this->runs->start($viewer, $subject, (string) $document->getKey(), $user, false);
        abort_if($result->outcome === 'denied', 404);

        if ($result->outcome !== 'queued') {
            throw new ApiDenied('conflict', [], [self::REFUSALS[$result->outcome] ?? 'unavailable']);
        }
        try {
            Bus::dispatch(new RunExtractionJob((string) $result->extractionId));
        } catch (Throwable $e) {
            // The row is already committed: close it, or the document stays blocked until the stale-queue reaper.
            $this->jobs->failQueued((string) $result->extractionId);

            throw $e;
        }

        return ['status' => 'queued', 'extraction_id' => $result->extractionId];
    }
}
