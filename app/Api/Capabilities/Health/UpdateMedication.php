<?php

namespace App\Api\Capabilities\Health;

class UpdateMedication extends UpdateRecord
{
    protected function kind(): string
    {
        return 'medication';
    }
}
