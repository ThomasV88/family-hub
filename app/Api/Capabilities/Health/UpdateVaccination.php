<?php

namespace App\Api\Capabilities\Health;

class UpdateVaccination extends UpdateRecord
{
    protected function kind(): string
    {
        return 'vaccination';
    }
}
