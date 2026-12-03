<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\Resources\Health\AiEntryResource;
use App\Medical\Queries\AiReviewQuery;
use App\Medical\Queries\DocumentQuery;
use App\Models\User;

/** The proposal of a document's newest reviewable run (or of the run in `extraction`) with its entries and decisions. A document with no reviewable run is a 409. */
class GetAiReview extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, private readonly AiReviewQuery $reviews)
    {
        parent::__construct($view, $documents);
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject, $document] = $this->document($user, $input, AccessLevel::Edit);
        $props = $this->reviews->review($viewer, $subject, (string) $document->getKey(), isset($input['extraction']) ? (string) $input['extraction'] : null) ?? abort(404);
        if (isset($props['redirect'])) {
            throw new ApiDenied('conflict', [], ['no_reviewable_run']);
        }

        return AiEntryResource::make($props);
    }
}
