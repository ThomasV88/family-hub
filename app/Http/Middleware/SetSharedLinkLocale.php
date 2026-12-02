<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;

/**
 * Locale for the sessionless shared-link routes: the `locale` cookie, then Accept-Language. It never asks for the signed-in
 * user, because resolving the user would start the session guard (and a remember-me cookie would query and refresh it).
 */
class SetSharedLinkLocale extends SetLocale
{
    protected function storedLocale(Request $request): ?string
    {
        return null;
    }
}
