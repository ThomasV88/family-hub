<?php

namespace App\Http\Middleware\Api;

use App\Api\ApiAccess;
use App\Api\ApiAccessMode;
use App\Api\ApiContext;
use App\Api\ApiDenied;
use App\Api\Tokens\ApiTokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The guard only proves the JWT is genuine and not revoked in oauth_access_tokens. Everything that must take effect on the
 * very next call is checked here from the database: the grant is active (not revoked, not past its own expiry), the holder
 * may still sign in, the admin kill switch is not `off`. Then the ApiContext is bound and last use recorded (at most once a minute).
 */
class EnsureApiTokenActive
{
    public function __construct(private readonly ApiTokenService $tokens, private readonly ApiAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->token();
        $tokenId = $token?->oauth_access_token_id;
        if ($user === null || ! is_string($tokenId) || $tokenId === '') {
            throw $this->unauthenticated();
        }

        $grant = $this->tokens->activeGrantFor($tokenId);
        if ($grant === null || (int) $grant->user_id !== (int) $user->getKey() || ! $user->canSignIn()) {
            throw $this->unauthenticated();
        }

        if ($this->access->mode() === ApiAccessMode::Off) {
            throw new ApiDenied('api_disabled');
        }

        ApiContext::bind(ApiContext::for($grant, $tokenId, array_values((array) $token->oauth_scopes)));
        $this->tokens->touchLastUsed($grant);

        return $next($request);
    }

    private function unauthenticated(): ApiDenied
    {
        return new ApiDenied('unauthenticated', ['WWW-Authenticate' => 'Bearer']);
    }
}
