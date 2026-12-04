<?php

namespace App\Oauth;

/**
 * Maps a redirect URI to the platform (config/oauth.php) that may use it. Exact entries are compared literally, patterns
 * are full-match expressions. No wildcard, no case folding, no userinfo, query or fragment beyond what an entry says.
 */
class RedirectAllowlist
{
    private const MAX_LENGTH = 512;

    public function platformFor(mixed $uri): ?string
    {
        if (! is_string($uri) || $uri === '' || strlen($uri) > self::MAX_LENGTH) {
            return null;
        }

        // Printable ASCII only: no whitespace or newline (a `$` anchor would accept a trailing "\n"), no unicode lookalikes.
        if (preg_match('/[^\x21-\x7e]/', $uri) === 1) {
            return null;
        }

        $parts = parse_url($uri);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        foreach ((array) config('oauth.platforms') as $platform => $rules) {
            if (in_array($uri, (array) ($rules['exact'] ?? []), true)) {
                return (string) $platform;
            }
        }

        // Patterns never match a query or a fragment.
        if (isset($parts['query']) || isset($parts['fragment']) || str_contains($uri, '?') || str_contains($uri, '#')) {
            return null;
        }
        if (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535)) {
            return null;
        }

        foreach ((array) config('oauth.platforms') as $platform => $rules) {
            foreach ((array) ($rules['patterns'] ?? []) as $pattern) {
                if (preg_match((string) $pattern, $uri) === 1) {
                    return (string) $platform;
                }
            }
        }

        return null;
    }

    /** Host part for the registry (kept as parsed, e.g. "chatgpt.com", "127.0.0.1", "[::1]"). */
    public static function hostOf(string $uri): string
    {
        return mb_substr((string) (parse_url($uri, PHP_URL_HOST) ?? ''), 0, 255);
    }
}
