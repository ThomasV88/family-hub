<?php

namespace App\Api\Tokens;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;

/** The token lifetimes an admin can choose (TOK-01). Days come from config('api.lifetimes'). */
enum Lifetime: string
{
    case D30 = 'd30';
    case D90 = 'd90';
    case Y1 = 'y1';
    case Unlimited = 'unlimited';

    /** The JWT lifetime: unlimited still gets a finite exp (20 years); api_grants.expires_at (null) is the authority. */
    public function interval(): CarbonInterval
    {
        $days = config('api.lifetimes.'.$this->value);

        return $days === null ? CarbonInterval::years(20) : CarbonInterval::days((int) $days);
    }

    public function expiresAt(CarbonImmutable $now): ?CarbonImmutable
    {
        $days = config('api.lifetimes.'.$this->value);

        return $days === null ? null : $now->addDays((int) $days);
    }
}
