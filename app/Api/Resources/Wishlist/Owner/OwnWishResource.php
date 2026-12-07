<?php

namespace App\Api\Resources\Wishlist\Owner;

use App\Api\ApiResource;
use App\Models\Wish;
use App\Wishlist\Catalog\WishPresenter;

/**
 * Owner-side wish: an explicit allowlist with no reservation, contribution, giver or co-buy field, and no image address
 * (only has_image; the bytes come from wishlist_get_wish_image). The recipient side of the API can only ever produce these keys.
 */
final class OwnWishResource implements ApiResource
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
        ];
    }

    /**
     * @param  array<string, mixed>  $w  one WishPresenter::present() row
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

        return $out;
    }

    /** @return array<string, mixed> */
    public static function fromModel(Wish $wish): array
    {
        $wish->loadMissing('urls');
        if ($wish->group_id !== null) {
            $wish->loadMissing('receivedBy:id,name');
        }

        return self::make(app(WishPresenter::class)->present($wish));
    }

    /**
     * One list as ListPage::propsFor / groupPropsFor present it to a recipient-side viewer.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    public static function listOf(array $props): array
    {
        $l = $props['list'];
        $out = [
            'owner' => $l['owner'],
            'is_manager' => $l['viewer_is_manager'],
            'can_edit' => $l['can_edit'],
            'wishes' => array_map(fn (array $w) => self::make($w), $l['wishes']),
            'received' => array_map(fn (array $w) => self::make($w), $l['received'] ?? []),
        ];
        if (isset($l['group'])) {
            $out['group'] = GroupResource::fromProps($l['group']);
        }

        return $out;
    }
}
