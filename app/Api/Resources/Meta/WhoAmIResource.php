<?php

namespace App\Api\Resources\Meta;

use App\Api\ApiResource;

final class WhoAmIResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'holder' => 'object',
            'locale' => 'string',
            'scopes' => 'array',
            'expires_at' => 'string|null',
            'modules' => 'object',
        ];
    }

    /**
     * @param  list<string>  $scopes  effective scopes
     * @param  array<string, array{level: string, access: string}>  $modules
     * @return array<string, mixed>
     */
    public static function make(int $id, string $name, string $locale, array $scopes, ?string $expiresAt, array $modules): array
    {
        return [
            'holder' => ['id' => $id, 'name' => $name],
            'locale' => $locale,
            'scopes' => $scopes,
            'expires_at' => $expiresAt,
            'modules' => $modules,
        ];
    }
}
