<?php

namespace App\Api\Capabilities\Health;

class UpdateAllergy extends UpdateRecord
{
    protected function kind(): string
    {
        return 'allergy';
    }
}
