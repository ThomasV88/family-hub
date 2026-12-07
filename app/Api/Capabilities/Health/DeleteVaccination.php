<?php

namespace App\Api\Capabilities\Health;

class DeleteVaccination extends DeleteRecord
{
    protected function kind(): string
    {
        return 'vaccination';
    }
}
