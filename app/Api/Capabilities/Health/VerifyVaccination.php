<?php

namespace App\Api\Capabilities\Health;

class VerifyVaccination extends VerifyRecord
{
    protected function kind(): string
    {
        return 'vaccination';
    }
}
