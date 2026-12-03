<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Shopping\ListService;

class CreateList implements CapabilityHandler
{
    public function __construct(private readonly ListService $lists, private readonly ListView $view) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $list = $this->lists->create($user, $input['name'], $input['store_id'] ?? null, $input['responsible_id'] ?? null);

        return $this->view->of($user, $list);
    }
}
