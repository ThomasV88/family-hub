<?php

namespace App\Api\Capabilities\Health;

class VerifyVisit extends VerifyRecord
{
    protected function kind(): string
    {
        return 'visit';
    }
}
