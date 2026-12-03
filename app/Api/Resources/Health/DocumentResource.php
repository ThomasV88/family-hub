<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;
use App\Medical\Retention;

/**
 * A document's metadata as the web person page shows it. Never the file, a storage path, a hash or a URL: the file is
 * a separate capability that needs the documents scope.
 */
final class DocumentResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['id' => 'string', 'kind' => 'string', 'title' => 'string', 'visit_id' => 'string|null', 'uploaded_on' => 'string', 'size_bytes' => 'integer', 'permanent_delete' => 'boolean'];
    }

    /** @return array<string, mixed> */
    public static function make(object $d): array
    {
        return [
            'id' => (string) $d->getKey(),
            'kind' => (string) $d->kind,
            'title' => (string) $d->title,
            'visit_id' => $d->visit_id === null ? null : (string) $d->visit_id,
            'uploaded_on' => $d->created_at->copy()->setTimezone((string) config('family.timezone'))->format('Y-m-d'),
            'size_bytes' => (int) $d->size_bytes,
            'permanent_delete' => Retention::canDeletePermanently($d->created_at),
        ];
    }
}
