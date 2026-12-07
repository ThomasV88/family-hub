<?php

namespace App\Shopping\Mail;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The per-member list e-mail budget (hour and day) for the API, kept in the SAME rate-limiter keys the web route uses through
 * the named limiter `shopping-mail` (AppServiceProvider), so a member cannot double the budget by mixing web and API.
 * The limits are read from that named limiter itself (never copied), and the stored key is what ThrottleRequests builds for a
 * named limiter with hashed keys: md5(limiter name . limit key). Like the web, every attempt counts, sent or not.
 */
final class MailQuota
{
    public const LIMITER = 'shopping-mail';

    /** @return int|null null when allowed (and counted), otherwise the seconds until the budget frees up */
    public function attempt(User $user): ?int
    {
        $limits = $this->limits($user);

        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }
        foreach ($limits as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }

        return null;
    }

    /** @return list<array{0: string, 1: int, 2: int}> storage key, max attempts, decay seconds */
    private function limits(User $user): array
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);
        $limiter = RateLimiter::limiter(self::LIMITER);

        $out = [];
        foreach ((array) $limiter($request) as $limit) {
            $out[] = [md5(self::LIMITER.$limit->key), $limit->maxAttempts, $limit->decaySeconds];
        }

        return $out;
    }
}
