<?php

namespace App\Api\Capabilities\Health;

class VerifyMedication extends VerifyRecord
{
    protected function kind(): string
    {
        return 'medication';
    }
}
