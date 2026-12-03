<?php

namespace App\Api\Capabilities\Health;

class DeleteVisit extends DeleteRecord
{
    protected function kind(): string
    {
        return 'visit';
    }
}
