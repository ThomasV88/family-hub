<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;

class GetList implements CapabilityHandler
{
    public function __construct(private readonly ListView $view) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return $this->view->find($user, (int) $input['list']);
    }
}
