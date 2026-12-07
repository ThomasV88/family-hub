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
 * may still sign in, the admin kill switch is not `off`. An OAuth token has no grant row of its own: its grant is the active
 * OAuth grant of (member, client), and the member must still pass mayUseApi(). Then the ApiContext is bound and last use recorded (at most once a minute).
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

        $clientId = (string) ($token->oauth_client_id ?? '');
        $grant = $this->tokens->activeGrantFor($tokenId, $user, $clientId);
        if ($grant === null || (int) $grant->user_id !== (int) $user->getKey() || ! $user->canSignIn()) {
            throw $this->unauthenticated();
        }
        // An OAuth grant lives only while the member may still connect assistants (admin or API access).
        if ($grant->isOauth() && ! $user->mayUseApi()) {
            throw $this->unauthenticated();
        }

        if ($this->access->mode() === ApiAccessMode::Off) {
            throw new ApiDenied('api_disabled');
        }

        $client = $grant->isOauth() ? (string) ($grant->profile?->platform ?? 'other') : 'personal';
        ApiContext::bind(ApiContext::for($grant, $tokenId, array_values((array) $token->oauth_scopes), $client));
        $this->tokens->touchLastUsed($grant);

        return $next($request);
    }

    private function unauthenticated(): ApiDenied
    {
        return new ApiDenied('unauthenticated', ['WWW-Authenticate' => 'Bearer']);
    }
}
