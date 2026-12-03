<?php

namespace App\Api\Capabilities\Health;

class DeleteMedication extends DeleteRecord
{
    protected function kind(): string
    {
        return 'medication';
    }
}
