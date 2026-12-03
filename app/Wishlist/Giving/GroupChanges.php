<?php

namespace App\Wishlist\Giving;

use App\Models\User;
use App\Models\WishlistGroup;
use App\Wishlist\Groups\GroupMode;
use App\Wishlist\Groups\GroupService;
use Illuminate\Support\Facades\DB;

/**
 * Group changes paired with the reservation purge in one transaction: the same sequence the web group controllers run,
 * for callers (the API) that have no controller. Rights are decided by GroupService under the group lock.
 */
final class GroupChanges
{
    public function __construct(private readonly GroupService $service, private readonly GroupReservationPurger $purger) {}

    /** A mode change cancels every reservation on the list in the same transaction (the group row stays locked). */
    public function update(User $actor, WishlistGroup $group, ?string $name, ?GroupMode $mode, bool $confirmed): void
    {
        DB::transaction(function () use ($actor, $group, $name, $mode, $confirmed) {
            if ($this->service->update($actor, $group, $name, $mode, $confirmed)) {
                $this->purger->purgeGroup($group->id);
            }
        });
    }

    /** @param  list<int>  $ids */
    public function syncMembers(User $actor, WishlistGroup $group, array $ids): void
    {
        DB::transaction(function () use ($actor, $group, $ids) {
            $changes = $this->service->syncMembers($actor, $group, $ids);
            // Gifts: a new member is recipient-side now. Shared: a removed member lost access.
            $affected = $group->mode === GroupMode::Gifts ? $changes['added'] : $changes['removed'];
            foreach ($affected as $userId) {
                $this->purger->purgeMember($group->id, $userId);
            }
        });
    }

    public function leave(User $actor, WishlistGroup $group): void
    {
        DB::transaction(function () use ($actor, $group) {
            if ($this->service->leave($actor, $group) === GroupMode::Shared) {
                $this->purger->purgeMember($group->id, $actor->id);
            }
        });
    }

    public function delete(User $actor, WishlistGroup $group): void
    {
        DB::transaction(fn () => $this->service->delete($actor, $group));
    }
}
