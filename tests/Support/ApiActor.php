<?php

namespace Tests\Support;

use App\Api\Tokens\ApiClientProvisioner;
use App\Api\Tokens\ApiTokenService;
use App\Api\Tokens\Lifetime;
use App\Models\User;

/** Mints real API tokens for tests, for any user (bypasses the admin rule on purpose). Tests only. */
final class ApiActor
{
    /** @param  list<string>  $scopes */
    public static function token(User $user, array $scopes, Lifetime $lifetime = Lifetime::D30): string
    {
        app(ApiClientProvisioner::class)->ensure();

        return app(ApiTokenService::class)->issue($user, 'test token', $scopes, $lifetime)->plainText;
    }

    /**
     * @param  list<string>  $scopes
     * @return array<string, string>
     */
    public static function headers(User $user, array $scopes, Lifetime $lifetime = Lifetime::D30): array
    {
        return ['Authorization' => 'Bearer '.self::token($user, $scopes, $lifetime), 'Accept' => 'application/json'];
    }
}
