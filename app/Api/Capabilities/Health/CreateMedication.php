<?php

namespace App\Api\Capabilities\Health;

class CreateMedication extends CreateRecord
{
    protected function kind(): string
    {
        return 'medication';
    }
}
