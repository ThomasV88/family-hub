<?php

namespace App\Http\Middleware\Api;

use App\Api\ApiDenied;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only `Authorization: Bearer <token>` may authenticate on /api. Runs before the guard, so a session cookie or the
 * `laravel_token` cookie (which Passport's guard would accept when no Bearer header is present) can never be used.
 */
class RejectNonBearer
{
    public function handle(Request $request, Closure $next): Response
    {
        if (preg_match('/^Bearer \S+$/', (string) $request->headers->get('Authorization')) !== 1) {
            throw new ApiDenied('unauthenticated', ['WWW-Authenticate' => 'Bearer']);
        }

        return $next($request);
    }
}
