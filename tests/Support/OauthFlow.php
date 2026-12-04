<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Pest\Support\HigherOrderTapProxy;

/**
 * The whole OAuth connect flow through the real endpoints (register, authorize, approve, token). Tests only.
 */
final class OauthFlow
{
    public const REDIRECTS = [
        'chatgpt' => 'https://chatgpt.com/connector_platform_oauth_redirect',
        'claude' => 'https://claude.ai/api/mcp/auth_callback',
        'local' => 'http://127.0.0.1:4455/cb',
    ];

    public const DEFAULT_SCOPES = ['todo:read', 'todo:write', 'shopping:read', 'shopping:write', 'recipes:read', 'recipes:write', 'wishlist:read', 'wishlist:write'];

    /** Registers a client the way an assistant does. */
    public static function register($t, string $platform = 'chatgpt'): string
    {
        return (string) $t->postJson('/oauth/register', ['redirect_uris' => [self::REDIRECTS[$platform]], 'client_name' => 'x'])->assertCreated()->json('client_id');
    }

    /**
     * Authorize as the member and approve the scopes; returns the code and the PKCE verifier.
     *
     * @param  list<string>  $scopes  consent ticks (mcp:use is always added)
     * @return array{code: string, verifier: string, state: string, redirect_uri: string}
     */
    public static function authorizeAndApprove($t, User $member, string $clientId, array $scopes, string $platform = 'chatgpt'): array
    {
        $t = $t instanceof HigherOrderTapProxy ? $t->target : $t;
        $pkce = OauthAuthorize::pkcePair();
        $redirect = self::REDIRECTS[$platform];
        $params = [
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => $redirect, 'scope' => 'mcp:use', 'state' => 'st'.bin2hex(random_bytes(4)),
            'code_challenge' => $pkce['challenge'], 'code_challenge_method' => 'S256',
            'resource' => rtrim((string) config('app.url'), '/').config('oauth.resource_path'),
        ];
        // A /mcp call before leaves the api guard as default; the browser side is the web guard.
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');
        $t->actingAs($member)->get('/oauth/authorize?'.http_build_query($params))->assertOk();
        $response = OauthAuthorize::approve($t, $scopes)->assertStatus(409);
        parse_str((string) parse_url((string) $response->headers->get('X-Inertia-Location'), PHP_URL_QUERY), $q);

        return ['code' => (string) $q['code'], 'verifier' => $pkce['verifier'], 'state' => (string) $q['state'], 'redirect_uri' => $redirect];
    }

    /** POST /oauth/token, form-encoded. */
    public static function token($t, array $params): TestResponse
    {
        return $t->post('/oauth/token', $params, ['Accept' => 'application/json']);
    }

    public static function refresh($t, string $clientId, string $refreshToken, array $extra = []): TestResponse
    {
        return self::token($t, ['grant_type' => 'refresh_token', 'client_id' => $clientId, 'refresh_token' => $refreshToken] + $extra);
    }

    /**
     * A member connected through the real endpoints.
     *
     * @param  list<string>|null  $scopes  consent ticks, default todo/shopping/recipes/wishlist read+write
     * @return array{access_token: string, refresh_token: string, client_id: string, expires_in: int, state: string, platform: string, scopes: list<string>}
     */
    public static function connect($t, User $member, ?array $scopes = null, string $platform = 'chatgpt'): array
    {
        $scopes ??= self::DEFAULT_SCOPES;
        $member->forceFill(['api_access' => true])->save();
        $clientId = self::register($t, $platform);
        $auth = self::authorizeAndApprove($t, $member, $clientId, $scopes, $platform);
        $json = self::token($t, [
            'grant_type' => 'authorization_code', 'client_id' => $clientId, 'code' => $auth['code'],
            'redirect_uri' => $auth['redirect_uri'], 'code_verifier' => $auth['verifier'],
        ])->assertOk()->json();

        return [
            'access_token' => $json['access_token'], 'refresh_token' => $json['refresh_token'], 'client_id' => $clientId,
            'expires_in' => (int) $json['expires_in'], 'state' => $auth['state'], 'platform' => $platform, 'scopes' => $scopes,
        ];
    }

    /** @return array<string, mixed> the claims of a JWT */
    public static function claims(string $jwt): array
    {
        return json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);
    }
}
