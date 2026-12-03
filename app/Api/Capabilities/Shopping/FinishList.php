<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\ListStateService;

class FinishList implements CapabilityHandler
{
    public function __construct(private readonly ListStateService $states, private readonly ListView $view) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $result = $this->states->finish($user, (int) $input['list'], $input['carry_name'] ?? null);

        return [
            'list' => $this->view->of($user, $result['list']),
            'carry' => $result['carry'] === null ? null : ['id' => $result['carry']->id, 'name' => $result['carry']->name],
        ];
    }
}
