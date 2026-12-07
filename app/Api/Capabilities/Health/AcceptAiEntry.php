<?php

namespace App\Api\Capabilities\Health;

use App\Medical\Viewer;
use App\Models\MedicalSubject;
use App\Models\User;

/** Creates the record from one proposed entry; `values` may edit the proposed fields first. */
class AcceptAiEntry extends DecideAiEntry
{
    protected function apply(Viewer $viewer, MedicalSubject $subject, string $extraction, string $entry, array $input, User $user): ?array
    {
        $values = $input['values'] ?? null;

        return $this->reviews->accept($viewer, $subject, $extraction, $entry, is_array($values) ? $values : null, $user);
    }
}
