<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\Shopping\RecipeShoppingBridge;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** All-or-nothing commit of the reviewed rows into a new or an open shopping list; the shopping services check the live Shopping level again. */
class AddToShopping implements CapabilityHandler
{
    public function __construct(private readonly RecipeShoppingBridge $bridge) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $rows = array_map(
            fn (array $row) => array_filter($row, fn ($v, $k) => $k === 'unit_id' || $v !== null, ARRAY_FILTER_USE_BOTH),
            array_values((array) $input['items']),
        );

        try {
            $result = $this->bridge->commit(
                $user,
                (int) $input['recipe'],
                (string) $input['target'],
                isset($input['list_id']) ? (int) $input['list_id'] : null,
                isset($input['name']) ? (string) $input['name'] : null,
                isset($input['store_id']) ? (int) $input['store_id'] : null,
                $rows,
            );
        } catch (HttpException $e) {
            // A list locked or finished since the preview: nothing was added.
            throw $e->getStatusCode() === 409 ? new ApiDenied('conflict', [], ['list_changed']) : $e;
        }

        return ['data' => ['list_id' => $result['listId'], 'list_name' => $result['listName'], 'count' => $result['count']]];
    }
}
