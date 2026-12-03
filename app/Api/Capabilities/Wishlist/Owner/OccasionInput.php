<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Models\User;
use App\Models\WishOccasion;
use App\Wishlist\WishlistMembers;
use Illuminate\Validation\ValidationException;

/** Fills a custom occasion from create/update input exactly as the web controller does. */
class OccasionInput
{
    public function __construct(private readonly WishlistMembers $members) {}

    /** @param  array<string, mixed>  $input */
    public function fill(WishOccasion $occasion, User $user, array $input): void
    {
        [$year, $month, $day] = array_map('intval', explode('-', (string) $input['date']));
        if ($year < 1900 || $year > 2200) {
            throw ValidationException::withMessages(['date' => 'occasions.error.date_invalid']);
        }
        $owner = $input['owner_id'] ?? null;
        if ($owner !== null && ! in_array((int) $owner, $this->members->ids($user), true)) {
            throw ValidationException::withMessages(['owner_id' => 'occasions.error.save_failed']);
        }
        $occasion->fill([
            'title' => trim((string) $input['title']),
            'month' => $month,
            'day' => $day,
            'year' => $input['yearly'] ? null : $year,
        ]);
        $occasion->forceFill(['owner_id' => $owner === null ? null : (int) $owner]);
    }
}
