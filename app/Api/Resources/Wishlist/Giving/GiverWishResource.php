<?php

namespace App\Api\Resources\Wishlist\Giving;

use App\Api\ApiResource;

/**
 * Giver-side wish: the owner-side fields plus the `reservation` block the web giver page shows (organizer, own state, co-buy
 * state, contributors and amounts). Only ever produced for callers on the giver side of the list.
 */
final class GiverWishResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'integer',
            'title' => 'string',
            'notes' => 'string|null',
            'price' => 'string|null',
            'currency' => 'string',
            'size_notes' => 'string|null',
            'priority' => 'string',
            'urls' => 'array',
            'has_image' => 'boolean',
            'received' => 'boolean',
            'received_by' => 'object|null',
            'reservation' => 'object|null',
        ];
    }

    /**
     * @param  array<string, mixed>  $w  a WishPresenter row, decorated with `reservation` by the giver side
     * @return array<string, mixed>
     */
    public static function make(array $w): array
    {
        $out = [
            'id' => $w['id'],
            'title' => $w['title'],
            'notes' => $w['notes'],
            'price' => $w['price'],
            'currency' => $w['currency'],
            'size_notes' => $w['size_notes'],
            'priority' => $w['priority'],
            'urls' => array_map(fn (array $u) => ['id' => $u['id'], 'url' => $u['url'], 'label' => $u['label'], 'host' => $u['host']], $w['urls']),
            'has_image' => ($w['image']['full_url'] ?? null) !== null,
            'received' => $w['received'],
        ];
        if (array_key_exists('received_by', $w)) {
            $out['received_by'] = $w['received_by'] === null ? null : ['id' => $w['received_by']['id'], 'name' => $w['received_by']['name']];
        }
        $out['reservation'] = ($w['reservation'] ?? null) === null ? null : self::reservation($w['reservation']);

        return $out;
    }

    /**
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    private static function reservation(array $r): array
    {
        return [
            'organizer' => ['id' => $r['organizer']['id'], 'name' => $r['organizer']['name']],
            'is_mine' => $r['is_mine'],
            'cobuy_state' => $r['cobuy_state'],
            'contributors' => array_map(fn (array $c) => [
                'id' => $c['id'],
                'name' => $c['name'],
                'amount' => $c['amount'],
                'is_organizer' => $c['is_organizer'],
                'is_me' => $c['is_me'],
            ], $r['contributors']),
            'pledged' => $r['pledged'],
            'people' => $r['people'],
            'i_joined' => $r['i_joined'],
            'my_amount' => $r['my_amount'],
        ];
    }

    /**
     * One list as GiverListPage::propsFor / groupPropsFor present it.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    public static function listOf(array $props): array
    {
        $l = $props['list'];
        $out = [
            'owner' => $l['owner'],
            'can_reserve' => $l['viewer_can_reserve'],
            'wishes' => array_map(fn (array $w) => self::make($w), $l['wishes']),
            'received' => array_map(fn (array $w) => self::make($w), $l['received'] ?? []),
        ];
        if (isset($l['group'])) {
            $out['group'] = [
                'id' => $l['group']['id'],
                'name' => $l['group']['name'],
                'mode' => $l['group']['mode'],
                'is_member' => $l['group']['is_member'],
                'members' => array_map(fn (array $m) => ['id' => $m['id'], 'name' => $m['name']], $l['group']['members']),
            ];
        }

        return $out;
    }

    /**
     * ShoppingSummary::forViewer rows.
     *
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    public static function shopping(array $summary): array
    {
        return ['groups' => array_map(function (array $g) {
            $row = ['owner' => ['id' => $g['owner']['id'], 'name' => $g['owner']['name']]];
            if (isset($g['group'])) {
                $row['group'] = ['id' => $g['group']['id'], 'name' => $g['group']['name']];
            }
            $row['items'] = array_map(fn (array $i) => [
                'wish_id' => $i['wish_id'],
                'title' => $i['title'],
                'price' => $i['price'],
                'currency' => $i['currency'],
                'cobuy_state' => $i['cobuy_state'],
                'is_organizer' => $i['is_organizer'],
                'my_amount' => $i['my_amount'],
            ], $g['items']);

            return $row;
        }, $summary['groups'])];
    }
}
