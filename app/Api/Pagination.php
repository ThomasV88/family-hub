<?php

namespace App\Api;

use Illuminate\Validation\ValidationException;

/**
 * P-05 pagination: an opaque cursor (base64url of the offset into the capability's fixed order). A malformed cursor is a
 * 422 validation_failed, never an error page. Page size limits are enforced by the capability rules (default 25, max 100).
 */
final class Pagination
{
    public const DEFAULT_LIMIT = 25;

    public const MAX_LIMIT = 100;

    /** Rules every list capability merges into its own. @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'cursor' => ['sometimes', 'string', 'max:100'],
        ];
    }

    /**
     * @param  iterable<int, mixed>  $items  the full ordered list
     * @return array{data: list<mixed>, next_cursor: string|null}
     */
    public static function slice(iterable $items, ?string $cursor, ?int $limit): array
    {
        $limit = $limit ?? self::DEFAULT_LIMIT;
        $offset = self::decode($cursor);
        $all = is_array($items) ? array_values($items) : iterator_to_array($items, false);
        $page = array_slice($all, $offset, $limit);
        $next = $offset + $limit < count($all) ? self::encode($offset + $limit) : null;

        return ['data' => $page, 'next_cursor' => $next];
    }

    public static function encode(int $offset): string
    {
        return rtrim(strtr(base64_encode((string) $offset), '+/', '-_'), '=');
    }

    private static function decode(?string $cursor): int
    {
        if ($cursor === null || $cursor === '') {
            return 0;
        }
        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($raw === false || ! ctype_digit($raw) || strlen($raw) > 9) {
            throw ValidationException::withMessages(['cursor' => 'invalid']);
        }

        return (int) $raw;
    }
}
