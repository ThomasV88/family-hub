<?php

namespace Tests\Support;

use App\Api\Tokens\Lifetime;
use App\Models\ApiGrant;
use App\Models\OauthClientProfile;
use App\Models\User;
use Laravel\Passport\Bridge\AccessTokenRepository;
use Laravel\Passport\Bridge\ClientRepository as BridgeClients;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\CryptKey;

/**
 * Mints real OAuth artefacts for tests without the authorize flow: a public auth-code client with its profile,
 * the OAuth grant row, and a genuine signed Passport JWT (persisted in oauth_access_tokens). Tests only.
 */
final class OauthTokens
{
    public static function client(string $platform = 'chatgpt'): Client
    {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Test client', ['https://example.test/callback'], false);

        (new OauthClientProfile)->forceFill([
            'client_id' => $client->getKey(),
            'platform' => $platform,
            'display_name' => ucfirst($platform),
            'source' => 'manual',
            'redirect_host' => 'example.test',
            'registered_at' => now(),
        ])->save();

        return $client;
    }

    /** @param  list<string>  $scopes */
    public static function grant(User $member, Client $client, array $scopes): ApiGrant
    {
        $grant = (new ApiGrant)->forceFill([
            'user_id' => $member->getKey(),
            'created_by_id' => $member->getKey(),
            'token_id' => null,
            'client_id' => $client->getKey(),
            'kind' => 'oauth',
            'name' => 'OAuth test',
            'scopes' => array_values($scopes),
            'lifetime' => Lifetime::Unlimited,
            'expires_at' => null,
        ]);
        $grant->save();

        return $grant;
    }

    /**
     * Issues a new access token (new token id each call, like a refresh) and returns the bearer string.
     *
     * @param  list<string>  $scopes
     */
    public static function mint(User $member, Client $client, array $scopes): string
    {
        $entityClient = app(BridgeClients::class)->getClientEntity((string) $client->getKey());
        $token = app(AccessTokenRepository::class)->getNewToken(
            $entityClient,
            array_map(fn (string $s) => new Scope($s), array_values($scopes)),
            (string) $member->getKey(),
        );
        $token->setIdentifier(bin2hex(random_bytes(40)));
        $token->setExpiryDateTime(new \DateTimeImmutable('+1 hour'));
        $token->setPrivateKey(new CryptKey('file://'.Passport::keyPath('oauth-private.key'), null, false));
        app(AccessTokenRepository::class)->persistNewAccessToken($token);

        return ApiActor::settle($token->toString());
    }

    /**
     * @param  list<string>  $scopes
     * @return array<string, string>
     */
    public static function headers(string $bearer): array
    {
        return ['Authorization' => 'Bearer '.$bearer, 'Accept' => 'application/json'];
    }
}
