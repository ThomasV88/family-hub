<?php

namespace App\Api\Capabilities\Health;

class VerifyAllergy extends VerifyRecord
{
    protected function kind(): string
    {
        return 'allergy';
    }
}
