<?php

namespace App\Http\Middleware\Api;

use App\Http\Middleware\SetLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/** The language of API messages is the token holder's saved language (default English); no cookie or header is read. */
class SetApiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->preferredLocale();
        $locale = in_array($locale, SetLocale::SUPPORTED, true) ? $locale : 'en';

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
