<?php

namespace App\Api;

use Illuminate\Support\Str;

/** Picks the record/subject/document ids for an audit row. Only digits or a UUID survive; everything else is dropped. */
final class AuditIds
{
    /**
     * @param  array<string, mixed>  $input  validated input merged with route params
     * @return array<string, string|int>
     */
    public static function from(Capability $capability, array $input): array
    {
        $meta = [];
        foreach ($capability->auditIds as $key => $metaKey) {
            if (! in_array($metaKey, ['record', 'subject', 'document'], true) || ! array_key_exists($key, $input)) {
                continue;
            }
            $id = self::clean($input[$key]);
            if ($id !== null) {
                $meta[$metaKey] = $id;
            }
        }

        return $meta;
    }

    public static function clean(mixed $value): string|int|null
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (! is_string($value) || strlen($value) > 120) {
            return null;
        }
        if (ctype_digit($value)) {
            return $value;
        }

        return Str::isUuid($value) ? strtolower($value) : null;
    }
}
