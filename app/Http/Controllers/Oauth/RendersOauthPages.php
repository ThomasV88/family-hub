<?php

namespace App\Http\Controllers\Oauth;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Our own error page and redirect building for the authorization endpoint: never raw JSON to a browser, never a redirect to an unvalidated URI. */
trait RendersOauthPages
{
    /** @param 'invalid_client'|'invalid_redirect'|'invalid_request'|'api_access_required'|'server_error' $code */
    protected function errorPage(Request $request, string $code, int $status = 400, ?string $returnUrl = null): Response
    {
        return Inertia::render('Oauth/Error', ['code' => $code, 'returnUrl' => $returnUrl])
            ->toResponse($request)
            ->setStatusCode($status);
    }

    /**
     * The redirect URI (already proven an exact registered match) with the given parameters appended.
     *
     * @param  array<string, string|null>  $params  null values are left out
     */
    protected function withParams(string $redirectUri, array $params): string
    {
        $query = http_build_query(array_filter($params, fn ($v) => $v !== null), '', '&', PHP_QUERY_RFC3986);

        return $redirectUri.(str_contains($redirectUri, '?') ? '&' : '?').$query;
    }
}
