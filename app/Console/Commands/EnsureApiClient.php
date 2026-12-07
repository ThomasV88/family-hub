<?php

namespace App\Console\Commands;

use App\Api\Tokens\ApiClientProvisioner;
use Illuminate\Console\Command;

class EnsureApiClient extends Command
{
    protected $signature = 'api:ensure-client';

    protected $description = 'Create the personal access client for API tokens if it does not exist (idempotent, prints the id only)';

    public function handle(ApiClientProvisioner $provisioner): int
    {
        $this->info('API personal access client: '.$provisioner->ensure());

        return self::SUCCESS;
    }
}
