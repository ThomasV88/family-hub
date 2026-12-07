<?php

namespace App\Wishlist\Occasions;

use App\Models\User;
use App\Models\WishOccasion;
use Illuminate\Support\Facades\DB;

/** Writes a member's birth date and name day. Authorization is the caller's job (OccasionAccess::canEditDates). */
final class MemberDatesService
{
    /** @param  array<string, mixed>  $data  validated input; an absent key is left untouched, null clears */
    public function update(User $actor, int $member, array $data): void
    {
        $actorId = $actor->id;

        DB::transaction(function () use ($data, $member, $actorId) {
            if (array_key_exists('birth_date', $data)) {
                User::query()->whereKey($member)->update(['birth_date' => $data['birth_date']]);
            }
            if (array_key_exists('nameday', $data)) {
                $existing = WishOccasion::query()->where('owner_id', $member)->where('kind', WishOccasion::NAMEDAY);
                $nameday = $data['nameday'];
                if ($nameday === []) {
                    return; // an empty object is neither a value nor an explicit clear (null clears)
                }
                if ($nameday === null || ! in_array($nameday['calendar'] ?? null, NameDayCalendar::calendars(), true)) {
                    $existing->delete();

                    return;
                }
                $row = $existing->first() ?? new WishOccasion;
                $row->fill([
                    'calendar' => $nameday['calendar'],
                    'name' => $nameday['name'],
                    'month' => (int) $nameday['month'],
                    'day' => (int) $nameday['day'],
                    'year' => null,
                    'title' => null,
                ]);
                $row->forceFill(['owner_id' => $member, 'kind' => WishOccasion::NAMEDAY, 'created_by_id' => $actorId])->save();
            }
        });
    }

    /** @return array{birth_date: ?string, nameday: ?array{calendar: string, name: string, month: int, day: int}} what is stored now */
    public function current(int $member): array
    {
        $birth = User::query()->whereKey($member)->first(['id', 'birth_date'])?->birth_date;
        $row = WishOccasion::query()->where('owner_id', $member)->where('kind', WishOccasion::NAMEDAY)->first();

        return [
            'birth_date' => $birth?->format('Y-m-d'),
            'nameday' => $row === null ? null : ['calendar' => $row->calendar, 'name' => $row->name, 'month' => (int) $row->month, 'day' => (int) $row->day],
        ];
    }
}
