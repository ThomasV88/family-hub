<?php

namespace App\Api\Capabilities\Health;

class CreateVaccination extends CreateRecord
{
    protected function kind(): string
    {
        return 'vaccination';
    }
}
