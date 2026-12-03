<?php

namespace App\Api\Capabilities\Health;

use App\Medical\Viewer;
use App\Models\MedicalSubject;
use App\Models\User;

/** Takes back a rejection of one proposed entry. */
class UndoAiEntry extends DecideAiEntry
{
    protected function apply(Viewer $viewer, MedicalSubject $subject, string $extraction, string $entry, array $input, User $user): ?array
    {
        return $this->reviews->undo($viewer, $subject, $extraction, $entry, $user);
    }
}
