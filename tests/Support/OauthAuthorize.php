<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Laravel\Passport\Client;
use Tests\TestCase;

/** Drives the browser side of the OAuth flow in tests: PKCE pair, authorize URL, approve and deny (as the consent page posts them). */
final class OauthAuthorize
{
    public const REDIRECT = 'https://chatgpt.com/connector_platform_oauth_redirect';

    /** @return array{verifier: string, challenge: string} */
    public static function pkcePair(): array
    {
        $verifier = self::b64u(random_bytes(40));

        return ['verifier' => $verifier, 'challenge' => self::b64u(hash('sha256', $verifier, true))];
    }

    /**
     * A valid request by default; overrides replace a parameter, a null override removes it.
     *
     * @param  array<string, string|null>  $overrides
     */
    public static function authorizeUrl(Client $client, array $overrides = [], ?string $challenge = null): string
    {
        $params = array_merge([
            'response_type' => 'code',
            'client_id' => (string) $client->getKey(),
            'redirect_uri' => (string) ($client->redirect_uris[0] ?? self::REDIRECT),
            'scope' => 'mcp:use',
            'state' => 'st4te',
            'code_challenge' => $challenge ?? self::pkcePair()['challenge'],
            'code_challenge_method' => 'S256',
            'resource' => rtrim((string) config('app.url'), '/').config('oauth.resource_path'),
        ], $overrides);

        return '/oauth/authorize?'.http_build_query(array_filter($params, fn ($v) => $v !== null));
    }

    /** @param  list<string>  $scopes */
    public static function approve(TestCase $t, array $scopes, ?string $authToken = null): TestResponse
    {
        $response = $t->withHeaders(['X-Inertia' => 'true'])->post('/oauth/authorize', [
            'auth_token' => $authToken ?? session('authToken'),
            'scopes' => $scopes,
        ]);
        $t->flushHeaders();

        return $response;
    }

    public static function deny(TestCase $t, ?string $authToken = null): TestResponse
    {
        $response = $t->withHeaders(['X-Inertia' => 'true'])->delete('/oauth/authorize', [
            'auth_token' => $authToken ?? session('authToken'),
        ]);
        $t->flushHeaders();

        return $response;
    }

    private static function b64u(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}
