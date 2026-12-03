<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Shopping\ItemResource;
use App\Models\User;
use App\Shopping\ItemState;
use App\Shopping\ListStateService;

class SetItemState implements CapabilityHandler
{
    public function __construct(private readonly ListStateService $states) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        return ItemResource::fromModel($this->states->setItemState($user, (int) $input['list'], (int) $input['item'], ItemState::from($input['state'])));
    }
}
