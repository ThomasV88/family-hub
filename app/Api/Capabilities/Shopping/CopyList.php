<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\ListStateService;

class CopyList implements CapabilityHandler
{
    public function __construct(private readonly ListStateService $states, private readonly ListView $view) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return $this->view->of($user, $this->states->copy($user, (int) $input['list'], $input['name'], (bool) $input['keep']));
    }
}
