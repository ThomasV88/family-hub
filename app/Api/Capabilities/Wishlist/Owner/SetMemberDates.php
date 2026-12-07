<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Occasions\MemberDatesService;
use App\Wishlist\Occasions\NameDayCalendar;
use App\Wishlist\Occasions\OccasionAccess;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Birth date and name day of a member, only where the web allows it (self, designated manager, admin; with wishlist edit). */
class SetMemberDates implements CapabilityHandler
{
    public function __construct(private readonly MemberDatesService $service, private readonly OccasionAccess $access) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $member = (int) $input['member'];
        // Unknown ids, non-members and unrelated members are one identical answer (404: the API never says which members exist).
        abort_unless($this->access->canEditDates($user, $member), 404);
        unset($input['member']);

        if (is_string($input['birth_date'] ?? null)) {
            $today = CarbonImmutable::now((string) config('family.timezone'))->format('Y-m-d');
            if ($input['birth_date'] > $today || (int) substr($input['birth_date'], 0, 4) < 1900) {
                throw ValidationException::withMessages(['birth_date' => 'occasions.error.birth_future']);
            }
        }
        $nameday = $input['nameday'] ?? null;
        if (is_array($nameday) && $nameday !== [] && ! NameDayCalendar::has((string) $nameday['calendar'], (string) $nameday['name'], (int) $nameday['month'], (int) $nameday['day'])) {
            throw ValidationException::withMessages(['nameday' => 'occasions.error.nameday_required']);
        }

        $this->service->update($user, $member, $input);

        return ['member' => $member, ...$this->service->current($member)];
    }
}
