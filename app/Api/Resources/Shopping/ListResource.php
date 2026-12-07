<?php

namespace App\Api\Resources\Shopping;

use App\Api\ApiResource;

/** Allowlists over ListPayload output: names, ids, states and abilities only. Nothing from the link-sharing side. */
final class ListResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'integer',
            'name' => 'string',
            'status' => 'string',
            'store' => 'object|null',
            'store_name' => 'string|null',
            'creator' => 'object',
            'responsible' => 'object',
            'remind_at' => 'string|null',
            'reminder_passed' => 'boolean',
            'locked_at' => 'string|null',
            'done_at' => 'string|null',
            'source' => 'object|null',
            'items' => 'array',
            'members' => 'object',
            'abilities' => 'object',
        ];
    }

    /**
     * @param  array<string, mixed>  $props  ListPayload::show()
     * @return array<string, mixed>
     */
    public static function make(array $props): array
    {
        $l = $props['list'];

        return [
            'id' => $l['id'],
            'name' => $l['name'],
            'status' => $l['status'],
            'store' => self::store($l['store']),
            'store_name' => $l['storeName'],
            'creator' => ['id' => $l['creator']['id'], 'name' => $l['creator']['name']],
            'responsible' => ['id' => $l['responsible']['id'], 'name' => $l['responsible']['name']],
            'remind_at' => $l['remindAt'],
            'reminder_passed' => $l['reminderPassed'],
            'locked_at' => $l['lockedAt'],
            'done_at' => $l['doneAt'],
            'source' => $l['source'],
            'items' => array_map(fn (array $i) => ItemResource::make($i), $props['items']),
            'members' => [
                'contributors' => array_map(fn (array $p) => self::person($p), $props['members']['contributors']),
                'viewers' => array_map(fn (array $p) => self::person($p), $props['members']['viewers']),
            ],
            'abilities' => self::abilities($props['abilities']),
        ];
    }

    /**
     * @param  array<string, mixed>  $row  one row of ListPayload::index()['lists']
     * @return array<string, mixed>
     */
    public static function summary(array $row): array
    {
        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'status' => $row['status'],
            'store' => self::store($row['store']),
            'responsible' => self::person($row['responsible']),
            'remind_at' => $row['remindAt'],
            'reminder_passed' => $row['reminderPassed'],
            'items_count' => $row['itemsCount'],
            'bought_count' => $row['boughtCount'],
            'unavailable_count' => $row['unavailableCount'],
            'abilities' => ['copy' => $row['abilities']['copy']],
        ];
    }

    /**
     * @param  array<string, mixed>  $row  one row of ListPayload::index()['archive']['data']
     * @return array<string, mixed>
     */
    public static function archived(array $row): array
    {
        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'done_at' => $row['doneAt'],
            'store_name' => $row['storeName'],
            'abilities' => ['copy' => $row['abilities']['copy']],
        ];
    }

    /** @param  array<string, mixed>|null  $store @return array<string, mixed>|null */
    private static function store(?array $store): ?array
    {
        return $store === null ? null : ['id' => $store['id'], 'name' => $store['name']];
    }

    /** @param  array<string, mixed>  $p @return array<string, mixed> */
    private static function person(array $p): array
    {
        return ['id' => $p['id'], 'name' => $p['name'], 'is_child' => $p['isChild']];
    }

    /** @param  array<string, bool>  $a @return array<string, bool> */
    private static function abilities(array $a): array
    {
        return [
            'edit_settings' => $a['editSettings'],
            'change_responsible' => $a['changeResponsible'],
            'set_reminder' => $a['setReminder'],
            'manage_members' => $a['manageMembers'],
            'edit_items' => $a['editItems'],
            'lock' => $a['lock'],
            'unlock' => $a['unlock'],
            'mark' => $a['mark'],
            'finish' => $a['finish'],
            'copy' => $a['copy'],
            'delete' => $a['delete'],
        ];
    }
}
