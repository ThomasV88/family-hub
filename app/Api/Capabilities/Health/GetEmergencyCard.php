<?php

namespace App\Api\Capabilities\Health;

use App\Access\Module;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Health\EmergencyCardResource;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Medical\EmergencyCard;
use App\Models\User;

/**
 * The emergency card, audited before it is built like the web (an unauditable read is never answered; the exception is
 * not caught). Safety data only.
 */
class GetEmergencyCard implements CapabilityHandler
{
    public function __construct(private readonly HealthView $view, private readonly AuditLogger $audit, private readonly EmergencyCard $card) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, (string) $input['person']);

        $this->audit->record(AuditEvent::MedicalExported, $user, [
            'subject' => (string) $subject->getKey(),
            'scope' => 'emergency',
            'format' => 'json',
        ], null, Module::Health);

        return EmergencyCardResource::make($this->card->props($viewer, $subject, $this->view->today()));
    }
}
