<?php

namespace App\Oauth;

use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\Tokens\ApiTokenService;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Bridge\RefreshTokenRepository;
use Laravel\Passport\Passport;

/**
 * Refresh-token rotation with a short grace window and reuse detection (OAUTH-01).
 *
 * League revokes a refresh token when it is exchanged. `rotated_at` records the first time that happened (never moved
 * by a retry, so the grace cannot be extended). Presenting a rotated token again:
 *  - within the grace window: still accepted (a lost response, a retry); league issues a fresh pair;
 *  - after it: theft or a replay. The whole (member, client) chain and the active grant are revoked and audited.
 * A token revoked without `rotated_at` (disconnect, revoke all) is simply dead. A refresh also needs the member to
 * still be allowed to use the API, an active grant, and the admin kill switch not to be off.
 */
class RotatingRefreshTokenRepository extends RefreshTokenRepository
{
    public function revokeRefreshToken(string $tokenId): void
    {
        $now = now();
        // The first rotation time is kept: where rotated_at is null only.
        Passport::refreshToken()->newQuery()->whereKey($tokenId)->whereNull('rotated_at')
            ->update(['revoked' => true, 'rotated_at' => $now]);
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        $row = Passport::refreshToken()->newQuery()->find($tokenId);
        if ($row === null) {
            return true;
        }

        $access = Passport::token()->newQuery()->find($row->access_token_id);
        if ($access === null) {
            return true;
        }
        $userId = (int) $access->user_id;
        $clientId = (string) $access->client_id;

        if (! $row->revoked) {
            return ! $this->mayRefresh($userId, $clientId);
        }

        if ($row->rotated_at === null) {
            return true;
        }

        if (Carbon::parse($row->rotated_at)->gt(now()->subSeconds((int) config('oauth.refresh_grace_seconds')))) {
            return ! $this->mayRefresh($userId, $clientId);
        }

        $this->revokeChain($userId, $clientId);

        return true;
    }

    private function mayRefresh(int $userId, string $clientId): bool
    {
        $user = User::query()->find($userId);
        if ($user === null || ! $user->mayUseApi()) {
            return false;
        }
        if (app(ApiAccess::class)->mode() === ApiAccessMode::Off) {
            return false;
        }

        return ApiGrant::query()->where('kind', 'oauth')->where('user_id', $userId)->where('client_id', $clientId)
            ->whereNull('revoked_at')->exists();
    }

    private function revokeChain(int $userId, string $clientId): void
    {
        DB::transaction(function () use ($userId, $clientId) {
            $grant = ApiGrant::query()->where('kind', 'oauth')->where('user_id', $userId)->where('client_id', $clientId)
                ->whereNull('revoked_at')->first();
            app(ApiTokenService::class)->revokeOauthClient($userId, $clientId, 'refresh_reuse');
            // Ids only. A chain that was already revoked (a second replay) is not audited again.
            if ($grant !== null) {
                app(AuditLogger::class)->record(AuditEvent::OauthRefreshReuse, null, ['grant' => $grant->getKey(), 'client' => $clientId], User::query()->find($userId));
            }
        });
    }
}
