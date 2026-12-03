<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Medical\Queries\AiReviewQuery;
use App\Medical\Queries\DocumentQuery;
use App\Medical\Viewer;
use App\Models\MedicalSubject;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Accept, reject or undo one entry of an AI proposal. The person and the extraction are looked up before the entry key
 * is looked at, so a hidden or unknown run is always a 404. A superseded proposal is a 409, a refused edit a 422 with field keys.
 */
abstract class DecideAiEntry extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, protected readonly AiReviewQuery $reviews)
    {
        parent::__construct($view, $documents);
    }

    /** @return array<string, mixed>|null */
    abstract protected function apply(Viewer $viewer, MedicalSubject $subject, string $extraction, string $entry, array $input, User $user): ?array;

    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->person($user, $input, AccessLevel::Edit);
        try {
            $result = $this->apply($viewer, $subject, (string) $input['extraction'], (string) ($input['entry'] ?? ''), $input, $user) ?? abort(404);
        } catch (ValidationException $e) {
            throw new ApiDenied('validation_failed', [], HealthForm::errorKeys($e->errors()));
        }
        if ($result['state'] === 'superseded') {
            throw new ApiDenied('conflict', [], ['superseded']);
        }

        return [
            'state' => $result['state'],
            'record_type' => $result['recordType'] ?? null,
            'record_id' => $result['recordId'] ?? null,
            'edited' => $result['edited'] ?? null,
            'pending' => $result['pending'] ?? null,
        ];
    }
}
