<?php

namespace App\Api\Capabilities\Health;

class CreateVisit extends CreateRecord
{
    protected function kind(): string
    {
        return 'visit';
    }
}
