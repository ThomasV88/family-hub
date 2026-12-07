<?php

namespace App\Api\Resources\Recipes;

use App\Api\ApiResource;

final class RecipeImportResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'string',
            'status' => 'string',
            'reason' => 'string|null',
            'host' => 'string',
            'text_cut' => 'boolean',
            'draft' => 'object|null',
        ];
    }

    /**
     * Ids, enums and the host only; the draft (the member's own validated extraction, ready imports only) is the same
     * data the web form is prefilled with. Never the page text, the prompt, the model output or the address path.
     *
     * @param  array{id: string, status: string, reason: string|null, host: string, textCut: bool}  $status
     * @param  array<string, mixed>|null  $draft  ImportPrefill::fromPayload() output
     * @return array<string, mixed>
     */
    public static function make(array $status, ?array $draft): array
    {
        return [
            'id' => $status['id'],
            'status' => $status['status'],
            'reason' => $status['reason'],
            'host' => $status['host'],
            'text_cut' => $status['textCut'],
            'draft' => $draft === null ? null : [
                'title' => $draft['title'],
                'description' => $draft['description'],
                'servings' => $draft['servings'],
                'prep_minutes' => $draft['prep_minutes'],
                'cook_minutes' => $draft['cook_minutes'],
                'categories' => $draft['categories'],
                'ingredients' => array_map(fn (array $i) => [
                    'name' => $i['name'], 'quantity' => $i['quantity'], 'unit_id' => $i['unit_id'], 'note' => $i['note'],
                ], $draft['ingredients']),
                'steps' => $draft['steps'],
                'source_url' => $draft['sourceUrl'],
                'import_id' => $draft['importId'],
            ],
        ];
    }
}
