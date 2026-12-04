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

        return self::settle(app(ApiTokenService::class)->issue($user, 'test token', $scopes, $lifetime)->plainText);
    }

    /**
     * Waits until the system clock has passed the token's `nbf`. In some Docker/WSL2 environments PHP's DateTimeImmutable
     * clock is not monotonic (it was measured to jump back by seconds on an idle container), so a token minted a few
     * milliseconds ago can look "not yet valid" to the guard and answer a spurious 401. Tests only: production tokens are
     * used long after they are issued.
     */
    public static function settle(string $jwt): string
    {
        $payload = json_decode((string) base64_decode(strtr(explode('.', $jwt)[1] ?? '', '-_', '+/')), true);
        $nbf = (float) ($payload['nbf'] ?? 0);
        $deadline = microtime(true) + 6;
        while ((float) (new \DateTimeImmutable)->format('U.u') < $nbf + 0.001 && microtime(true) < $deadline) {
            usleep(20000);
        }

        return $jwt;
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
