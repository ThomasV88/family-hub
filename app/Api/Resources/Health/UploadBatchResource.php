<?php

namespace App\Api\Resources\Health;

use App\Api\ApiResource;

/** An upload batch as an explicit allowlist: ids, states, titles, counts and limits; never file paths or recognised text. */
final class UploadBatchResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['batch' => 'object', 'items' => 'array', 'limits' => 'object|null', 'ai' => 'object|null'];
    }

    /**
     * @param  array<string, mixed>  $props  UploadBatchQuery::page()
     * @return array<string, mixed>
     */
    public static function page(array $props): array
    {
        return self::status($props) + [
            'limits' => [
                'max_files' => (int) $props['limits']['maxFiles'],
                'max_mb' => (int) $props['limits']['maxMb'],
                'max_rescans' => (int) $props['limits']['maxRescans'],
            ],
            'ai' => [
                'available' => (bool) $props['ai']['available'],
                'notice_acknowledged' => (bool) $props['ai']['noticeAcknowledged'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $props  UploadBatchQuery::status()
     * @return array<string, mixed>
     */
    public static function status(array $props): array
    {
        $b = $props['batch'];

        return [
            'batch' => [
                'id' => (string) $b['id'],
                'status' => (string) $b['status'],
                'expires_at' => (string) $b['expiresAt'],
                'current_item_id' => $b['currentItemId'],
                'counts' => [
                    'total' => (int) $b['counts']['total'],
                    'done' => (int) $b['counts']['done'],
                    'review' => (int) $b['counts']['review'],
                    'processing' => (int) $b['counts']['processing'],
                    'failed' => (int) $b['counts']['failed'],
                ],
            ],
            'items' => array_map(fn (array $i) => [
                'id' => (string) $i['id'],
                'position' => (int) $i['position'],
                'document_id' => (string) $i['documentId'],
                'title' => (string) $i['title'],
                'kind' => (string) $i['kind'],
                'state' => (string) $i['state'],
                'rescan_count' => (int) $i['rescanCount'],
                'duplicate_of' => $i['duplicateOf'],
                'available_at' => $i['availableAt'] ?? null,
                'failure_code' => $i['failureCode'] ?? null,
                'pending' => $i['pending'] ?? null,
            ], array_values($props['items'])),
        ];
    }
}
