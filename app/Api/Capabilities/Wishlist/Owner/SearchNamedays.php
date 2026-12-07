<?php

namespace App\Api\Capabilities\Wishlist\Owner;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use App\Wishlist\Occasions\NameDayCalendar;

class SearchNamedays implements CapabilityHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        return ['results' => NameDayCalendar::search((string) $input['calendar'], (string) ($input['q'] ?? ''), 8)];
    }
}
