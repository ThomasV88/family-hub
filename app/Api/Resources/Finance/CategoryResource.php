<?php

namespace App\Api\Resources\Finance;

use App\Api\ApiResource;

final class CategoryResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['id' => 'string', 'kind' => 'string', 'default_key' => 'string|null', 'name' => 'string|null'];
    }

    /** @return array<string, mixed> */
    public static function make(object $category): array
    {
        return [
            'id' => (string) $category->id,
            'kind' => (string) $category->kind,
            'default_key' => $category->default_key,
            'name' => $category->name,
        ];
    }
}
