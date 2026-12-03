<?php

namespace App\Api\Capabilities\Health;

class CreateAllergy extends CreateRecord
{
    protected function kind(): string
    {
        return 'allergy';
    }
}
