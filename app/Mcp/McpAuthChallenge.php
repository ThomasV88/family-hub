<?php

namespace App\Mcp;

use Illuminate\Http\Request;

/**
 * WWW-Authenticate values for /mcp (RFC 9728 resource_metadata, RFC 6750 errors). Every URL is built from
 * config('app.url') and never from the request, so a hostile Host header cannot redirect a client to another origin.
 */
final class McpAuthChallenge
{
    public static function metadataUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/.well-known/oauth-protected-resource'.config('oauth.resource_path');
    }

    /** The 401 challenge. `invalid_token` is added when a credential was sent (and refused). */
    public static function forRequest(Request $request): string
    {
        // Passport's guard blanks the Authorization header of a refused token (it stays present, empty), so has() is the test.
        $error = $request->headers->has('Authorization') ? 'error="invalid_token", ' : '';

        return 'Bearer '.$error.'resource_metadata="'.self::metadataUrl().'", scope="'.config('oauth.scope').'"';
    }

    public static function insufficientScope(string $scope): string
    {
        return 'Bearer error="insufficient_scope", scope="'.$scope.'", resource_metadata="'.self::metadataUrl().'"';
    }
}
