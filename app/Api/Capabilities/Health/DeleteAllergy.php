<?php

namespace App\Api\Capabilities\Health;

class DeleteAllergy extends DeleteRecord
{
    protected function kind(): string
    {
        return 'allergy';
    }
}
