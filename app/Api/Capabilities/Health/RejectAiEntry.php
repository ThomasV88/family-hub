<?php

namespace App\Api\Capabilities\Health;

use App\Medical\Viewer;
use App\Models\MedicalSubject;
use App\Models\User;

/** Rejects one proposed entry. */
class RejectAiEntry extends DecideAiEntry
{
    protected function apply(Viewer $viewer, MedicalSubject $subject, string $extraction, string $entry, array $input, User $user): ?array
    {
        return $this->reviews->reject($viewer, $subject, $extraction, $entry, $user);
    }
}
