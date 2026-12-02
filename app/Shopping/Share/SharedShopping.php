<?php

namespace App\Shopping\Share;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Shopping\ItemState;
use App\Shopping\ListStatus;
use Illuminate\Support\Facades\DB;

/**
 * What the holder of a public link may do: start the shopping, mark items, finish. Mirrors ListStateService, with the user
 * columns (locked_by, state_changed_by, done_by) left null and the link recorded as shopper. Every call re-reads the link
 * and locks the list row, then re-checks the status under the lock; targets are absolute so a retry converges.
 * No unlock, no item edits, no carry-over list.
 */
final class SharedShopping
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function start(ShoppingShareLink $link): void
    {
        DB::transaction(function () use ($link) {
            [$link, $list] = $this->lock($link);
            abort_if($list->status === ListStatus::Done, 409);
            if ($list->status === ListStatus::Locked) {
                $this->claim($list, $link);

                return;
            }
            abort_unless(ShoppingItem::query()->where('list_id', $list->id)->exists(), 409);

            $list->forceFill([
                'status' => ListStatus::Locked, 'locked_at' => now(), 'locked_by' => null, 'shopper_link_id' => $link->id,
            ])->save();
        });
    }

    public function setItemState(ShoppingShareLink $link, int $itemId, ItemState $state): void
    {
        DB::transaction(function () use ($link, $itemId, $state) {
            [$link, $list] = $this->lock($link);
            abort_unless($list->status === ListStatus::Locked, 409);

            $item = ShoppingItem::query()->where('list_id', $list->id)->whereKey($itemId)->firstOrFail();
            if ($item->state !== $state) {
                $item->forceFill(['state' => $state, 'state_changed_at' => now(), 'state_changed_by' => null])->save();
                $list->touch();
            }
            $this->claim($list, $link);
        });
    }

    public function finish(ShoppingShareLink $link): void
    {
        DB::transaction(function () use ($link) {
            [$link, $list] = $this->lock($link);
            if ($list->status === ListStatus::Done) {
                return;
            }
            abort_unless($list->status === ListStatus::Locked, 409);
            abort_if(ShoppingItem::query()->where('list_id', $list->id)->where('state', ItemState::Pending->value)->exists(), 409);

            $list->forceFill([
                'status' => ListStatus::Done,
                'done_at' => now(),
                'done_by' => null,
                'store_name' => $list->store_id === null ? $list->store_name : $list->store?->name,
                'shopper_link_id' => $list->shopper_link_id ?? $link->id,
            ])->save();

            $this->audit->record(AuditEvent::ShoppingShareFinished, null, ['list' => $list->id, 'link' => $link->id]);
        });
    }

    /** @return array{0: ShoppingShareLink, 1: ShoppingList} the link (still active) and the locked list row */
    private function lock(ShoppingShareLink $link): array
    {
        $fresh = ShoppingShareLink::query()->whereKey($link->id)->whereNull('revoked_at')->lockForUpdate()->first();
        abort_if($fresh === null, 404);
        $list = ShoppingList::query()->lockForUpdate()->findOrFail($fresh->list_id);

        return [$fresh, $list];
    }

    private function claim(ShoppingList $list, ShoppingShareLink $link): void
    {
        if ($list->shopper_link_id === null) {
            $list->forceFill(['shopper_link_id' => $link->id])->save();
        }
    }
}
