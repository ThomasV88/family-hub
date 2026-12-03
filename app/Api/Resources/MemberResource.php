<?php

namespace App\Api\Resources;

use App\Api\ApiResource;

final class MemberResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['id' => 'integer', 'name' => 'string'];
    }

    /**
     * @param  array{id: int, name: string}  $m
     * @return array{id: int, name: string}
     */
    public static function make(array $m): array
    {
        return ['id' => $m['id'], 'name' => $m['name']];
    }
}
