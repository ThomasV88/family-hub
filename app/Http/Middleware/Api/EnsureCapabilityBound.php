<?php

namespace App\Http\Middleware\Api;

use App\Api\ApiDenied;
use App\Api\CapabilityRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fail closed: a route in the api group answers only when it carries a `_capability` default that names a registered
 * capability whose route name matches. Anything else is a 403, so a route added without a capability can never leak data.
 */
class EnsureCapabilityBound
{
    public const ATTRIBUTE = 'api.capability';

    public function __construct(private readonly CapabilityRegistry $registry) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->has(self::ATTRIBUTE)) {
            return $next($request); // listed in the group and on the route: check once
        }

        $route = $request->route();
        $name = $route?->defaults['_capability'] ?? null;
        $capability = is_string($name) ? $this->registry->find($name) : null;

        if ($capability === null || $route->getName() !== $capability->routeName()) {
            throw new ApiDenied('forbidden');
        }
        $request->attributes->set(self::ATTRIBUTE, $capability);

        return $next($request);
    }
}
