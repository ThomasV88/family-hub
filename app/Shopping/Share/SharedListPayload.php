<?php

namespace App\Shopping\Share;

use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Models\ShoppingUnit;
use App\Shopping\ListStatus;
use Carbon\CarbonInterface;

/**
 * The only data a public link reveals. Explicit allowlist: the list name and status, the store name, the owner's display
 * name, the name entered for this link, the items and the unit names. No e-mail, user id, member, responsible person,
 * other list, image, reminder or setting.
 */
final class SharedListPayload
{
    /** @return array<string, mixed> */
    public static function for(ShoppingShareLink $link, string $token): array
    {
        $list = ShoppingList::query()->with(['store:id,name', 'creator:id,name'])->findOrFail($link->list_id);
        $items = ShoppingItem::query()->where('list_id', $list->id)->orderBy('position')->orderBy('id')->get();
        $status = $list->status;

        return [
            'list' => [
                'name' => $list->name,
                'status' => $status->value,
                'storeName' => $list->store?->name ?? $list->store_name,
                'ownerName' => $list->creator?->name,
                'forName' => $link->name,
                'isShopper' => $list->shopper_link_id === $link->id,
                'lockedAt' => self::iso($list->locked_at),
                'doneAt' => self::iso($list->done_at),
            ],
            'items' => $items->map(fn (ShoppingItem $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'quantity' => (string) $i->quantity,
                'unitId' => $i->unit_id,
                'note' => $i->note,
                'state' => $i->state->value,
            ])->values()->all(),
            'units' => ShoppingUnit::query()->orderBy('position')->orderBy('id')->get()
                ->map(fn (ShoppingUnit $u) => [
                    'id' => $u->id,
                    'key' => $u->key,
                    'names' => $u->key === null ? ['en' => $u->name_en, 'sk' => $u->name_sk, 'pl' => $u->name_pl] : null,
                ])->values()->all(),
            'abilities' => [
                'start' => $status === ListStatus::Open && $items->isNotEmpty(),
                'mark' => $status === ListStatus::Locked,
                'finish' => $status === ListStatus::Locked,
            ],
            'token' => $token,
        ];
    }

    private static function iso(?CarbonInterface $at): ?string
    {
        return $at?->setTimezone(config('family.timezone'))->toIso8601String();
    }
}
