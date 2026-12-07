<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\Resources\Shopping\ListResource;
use App\Models\ShoppingList;
use App\Models\User;
use App\Shopping\Queries\ListPayload;
use App\Shopping\Queries\ListQuery;
use App\Shopping\ShoppingAccess;

/** One list as the API shows it, for the reads and for the writes that answer with the list. Hidden and unknown lists are the same 404. */
class ListView
{
    public function __construct(private readonly ShoppingAccess $access, private readonly ListPayload $payload) {}

    /** @return array<string, mixed> */
    public function find(User $user, int $listId): array
    {
        $model = ListQuery::visibleTo($user)->whereKey($listId)->first();
        abort_if($model === null || ! $this->access->canView($user, $model), 404);

        return $this->of($user, $model);
    }

    /** @return array<string, mixed> */
    public function of(User $user, ShoppingList $list): array
    {
        return ListResource::make($this->payload->show($user, $list));
    }
}
