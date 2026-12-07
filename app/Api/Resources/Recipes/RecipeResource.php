<?php

namespace App\Api\Resources\Recipes;

use App\Api\ApiResource;

final class RecipeResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'integer',
            'title' => 'string',
            'description' => 'string|null',
            'servings' => 'integer|null',
            'prep_minutes' => 'integer|null',
            'cook_minutes' => 'integer|null',
            'visibility' => 'string',
            'source_url' => 'string|null',
            'source_host' => 'string|null',
            'created_via' => 'string',
            'author' => 'object',
            'categories' => 'array',
            'ingredients' => 'array',
            'steps' => 'array',
            'photos' => 'array',
            'state' => 'object',
            'abilities' => 'object',
        ];
    }

    /**
     * @param  array<string, mixed>  $p  RecipePayload::show() output
     * @return array<string, mixed>
     */
    public static function make(array $p): array
    {
        $r = $p['recipe'];
        $s = $p['state'];
        $a = $p['abilities'];

        return [
            'id' => $r['id'],
            'title' => $r['title'],
            'description' => $r['description'],
            'servings' => $r['servings'],
            'prep_minutes' => $r['prepMinutes'],
            'cook_minutes' => $r['cookMinutes'],
            'visibility' => $r['visibility'],
            'source_url' => $r['sourceUrl'],
            'source_host' => $r['sourceHost'],
            'created_via' => $r['createdVia'],
            'author' => ['id' => $r['author']['id'], 'name' => $r['author']['name'], 'is_me' => $r['author']['isMe']],
            'categories' => $r['categories'],
            'ingredients' => array_map(fn (array $i) => [
                'id' => $i['id'], 'name' => $i['name'], 'quantity' => $i['quantity'], 'unit_id' => $i['unitId'], 'note' => $i['note'],
            ], $r['ingredients']),
            'steps' => array_map(fn (array $st) => ['id' => $st['id'], 'body' => $st['body']], $r['steps']),
            // Ids only: the bytes are downloaded through recipes_get_photo.
            'photos' => array_map(fn (array $ph) => ['id' => $ph['id'], 'position' => $ph['position'], 'is_main' => $ph['isMain']], $r['photos']),
            'state' => [
                'favourite' => $s['favourite'],
                'note' => $s['note'],
                'servings' => $s['servings'],
                'ticked_ingredient_ids' => $s['tickedIngredientIds'],
                'done_step_ids' => $s['doneStepIds'],
            ],
            'abilities' => [
                'edit' => $a['edit'], 'delete' => $a['delete'], 'change_visibility' => $a['changeVisibility'], 'add_to_shopping' => $a['addToShopping'],
            ],
        ];
    }
}
