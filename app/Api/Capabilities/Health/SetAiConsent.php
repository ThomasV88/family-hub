<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\ConsentAudit;
use App\Medical\Queries\SubjectQuery;
use App\Models\User;

/**
 * SENSITIVE consent action: the per-person AI setting through SubjectQuery::setConsent like the web (which records
 * MedicalConsentChanged itself). Hidden, unknown or view-only person is 404. Audited as api_consent_recorded in the
 * same transaction, before the change.
 */
class SetAiConsent implements CapabilityHandler
{
    public function __construct(
        private readonly HealthView $view,
        private readonly SubjectQuery $subjects,
        private readonly ConsentAudit $consent,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, (string) $input['person'], AccessLevel::Edit);
        $value = filter_var($input['value'], FILTER_VALIDATE_BOOLEAN);

        $stored = $this->consent->within($user, 'health_ai_consent', (string) $subject->getKey(), $value ? 'on' : 'off', fn () => $this->subjects->setConsent($viewer, $subject, $value));
        abort_if($stored === false, 404);

        return ['person' => (string) $subject->getKey(), 'ai_consent' => $value];
    }
}
