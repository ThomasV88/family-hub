<?php

namespace App\Http\Controllers\Oauth;

use App\Api\ApiScopes;
use App\Models\User;
use App\Oauth\ConsentScopes;
use App\Oauth\OauthGrantService;
use App\Security\SensitiveSession;
use App\Security\StaleGateResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Http\Controllers\ConvertsPsrResponses;
use Laravel\Passport\Http\Controllers\RetrievesAuthRequestFromSession;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * POST /oauth/authorize: the member approved. Scopes are narrowed to exactly what they ticked (and what their live
 * levels allow); finance, health and delete need a recent re-authentication. Session handling follows Passport's
 * ApproveAuthorizationController (vendor/laravel/passport/src/Http/Controllers/ApproveAuthorizationController.php).
 */
class ApproveController
{
    use ConvertsPsrResponses, RendersOauthPages, RetrievesAuthRequestFromSession;

    public function __construct(
        private readonly AuthorizationServer $server,
        private readonly ClientRepository $clients,
        private readonly OauthGrantService $grants,
    ) {}

    public function __invoke(Request $request, ResponseInterface $psrResponse, SensitiveSession $sensitive): Response
    {
        /** @var User $user */
        $user = $request->user();

        // Check the CSRF-like auth token WITHOUT consuming it, so a 422 or 423 can be corrected and replayed.
        $sessionToken = $request->session()->get('authToken');
        $given = $request->input('auth_token');
        if (! is_string($given) || $given === '' || ! is_string($sessionToken) || ! hash_equals($sessionToken, $given)) {
            $request->session()->forget(['authToken', 'authRequest']);

            return $this->errorPage($request, 'invalid_request');
        }

        $chosen = $request->input('scopes', []);
        $scopes = ConsentScopes::validated($user, is_array($chosen) ? $chosen : []);

        if (ConsentScopes::needsReauth($scopes) && ! $sensitive->recentlyConfirmed()) {
            return StaleGateResponse::make('confirm_required', $user);
        }

        try {
            $authRequest = $this->getAuthRequestFromSession($request);
        } catch (Throwable) {
            return $this->errorPage($request, 'invalid_request');
        }
        $client = $this->clients->findActive($authRequest->getClient()->getIdentifier());
        if ($client === null || (string) $authRequest->getUser()?->getIdentifier() !== (string) $user->getAuthIdentifier()) {
            return $this->errorPage($request, 'invalid_request');
        }

        $final = [ApiScopes::MCP_USE, ...$scopes];
        $authRequest->setScopes(array_map(fn (string $s) => new Scope($s), $final));
        $authRequest->setAuthorizationApproved(true);

        $this->grants->grant($user, $client, $final);

        try {
            $response = $this->convertResponse($this->server->completeAuthorizationRequest($authRequest, $psrResponse));
        } catch (OAuthServerException $e) {
            $response = $this->convertResponse($e->generateHttpResponse($psrResponse));
        }

        $location = (string) $response->headers->get('Location');

        return $location !== '' ? Inertia::location($location) : $this->errorPage($request, 'server_error', 500);
    }
}
