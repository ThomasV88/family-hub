<?php

namespace App\Api\Resources\Wishlist\Owner;

use App\Api\ApiResource;
use App\Models\WishOccasion;

/** Occasions page and custom occasions. A birth year only appears where the web shows it (birth_date, editors only). */
final class OccasionResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'integer',
            'title' => 'string',
            'month' => 'integer',
            'day' => 'integer',
            'year' => 'integer|null',
            'owner' => 'object|null',
            'can_edit' => 'boolean',
        ];
    }

    /**
     * @param  array<string, mixed>  $row  one `custom` row of OccasionsPage::props
     * @return array<string, mixed>
     */
    public static function make(array $row): array
    {
        return [
            'id' => $row['id'],
            'title' => $row['title'],
            'month' => $row['month'],
            'day' => $row['day'],
            'year' => $row['year'],
            'owner' => $row['owner'] === null ? null : ['id' => $row['owner']['id'], 'name' => $row['owner']['name']],
            'can_edit' => $row['can_edit'],
        ];
    }

    /** @return array<string, mixed> */
    public static function fromModel(WishOccasion $o, bool $canEdit): array
    {
        $o->loadMissing('owner:id,name');

        return self::make([
            'id' => $o->id,
            'title' => $o->title,
            'month' => $o->month,
            'day' => $o->day,
            'year' => $o->year,
            'owner' => $o->owner === null ? null : ['id' => $o->owner->id, 'name' => $o->owner->name],
            'can_edit' => $canEdit,
        ]);
    }

    /**
     * @param  array<string, mixed>  $p  OccasionsPage::props
     * @return array<string, mixed>
     */
    public static function page(array $p): array
    {
        return [
            'upcoming' => array_map(fn (array $u) => [
                'key' => $u['key'],
                'type' => $u['type'],
                'owner' => $u['owner'] === null ? null : ['id' => $u['owner']['id'], 'name' => $u['owner']['name']],
                'title' => $u['title'],
                'date' => $u['date'],
                'days_away' => $u['days_away'],
                'occasion_id' => $u['occasion_id'],
            ], $p['upcoming']),
            'members' => array_map(fn (array $m) => [
                'id' => $m['id'],
                'name' => $m['name'],
                'is_viewer' => $m['is_viewer'],
                'birth' => $m['birth'],
                'birth_date' => $m['birth_date'],
                'nameday' => $m['nameday'],
                'can_edit_dates' => $m['can_edit_dates'],
            ], $p['members']),
            'custom' => array_map(fn (array $c) => self::make($c), $p['custom']),
            'can_add' => $p['can_add'],
            'today' => $p['today'],
        ];
    }
}
