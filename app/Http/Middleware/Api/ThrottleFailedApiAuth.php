<?php

namespace App\Http\Middleware\Api;

use App\Api\ApiDenied;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Failed authentication (401) is counted per IP; past the limit the request is refused before any token work.
 * The key holds the IP only, never the Authorization header or the token.
 */
class ThrottleFailedApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = 'api-auth-fail:'.$request->ip();
        $max = (int) config('api.throttles.unauthenticated');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new ApiDenied('too_many_requests', ['Retry-After' => (string) max(1, RateLimiter::availableIn($key))]);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 401) {
            RateLimiter::hit($key, 60);
        }

        return $response;
    }
}
