<?php

namespace App\Api\Capabilities\Recipes;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Recipes\Shopping\RecipeShoppingBridge;

/** The review data of "add to shopping list": ingredient rows with catalogue matches, the lists the caller may add to, the units. Shown fields only, no images. */
class PreviewShopping implements CapabilityHandler
{
    public function __construct(private readonly RecipeShoppingBridge $bridge) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $p = $this->bridge->preview($user, (int) $input['recipe']);

        return ['data' => [
            'base_servings' => $p['baseServings'],
            'lists' => array_map(fn (array $l) => [
                'id' => $l['id'],
                'name' => $l['name'],
                'store_name' => $l['storeName'],
                'pending' => array_map(fn (array $i) => [
                    'catalog_item_id' => $i['catalogItemId'], 'unit_id' => $i['unitId'], 'quantity' => $i['quantity'],
                ], $l['pending']),
            ], $p['lists']),
            'stores' => $p['stores'],
            'catalog' => array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name'], 'default_unit_id' => $c['defaultUnitId']], $p['catalog']),
            'units' => $p['units'],
            'rows' => array_map(fn (array $r) => [
                'ingredient_id' => $r['ingredientId'],
                'name' => $r['name'],
                'quantity' => $r['quantity'],
                'unit_id' => $r['unitId'],
                'note' => $r['note'],
                'match' => ['tier' => $r['match']['tier'], 'catalog_item_id' => $r['match']['catalogItemId'], 'catalog_name' => $r['match']['catalogName']],
                'suggested_unit_id' => $r['suggestedUnitId'],
            ], $p['rows']),
            'limits' => ['name_max' => $p['limits']['nameMax'], 'items_max' => $p['limits']['itemsMax']],
        ]];
    }
}
