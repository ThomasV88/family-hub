<?php

namespace App\Http\Controllers\Oauth;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Passport\Http\Controllers\ConvertsPsrResponses;
use Laravel\Passport\Http\Controllers\RetrievesAuthRequestFromSession;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** DELETE /oauth/authorize: the member said no. The client gets access_denied with its state; no grant changes. Follows vendor/laravel/passport/src/Http/Controllers/DenyAuthorizationController.php. */
class DenyController
{
    use ConvertsPsrResponses, RendersOauthPages, RetrievesAuthRequestFromSession;

    public function __construct(private readonly AuthorizationServer $server) {}

    public function __invoke(Request $request, ResponseInterface $psrResponse): Response
    {
        try {
            $authRequest = $this->getAuthRequestFromSession($request);
        } catch (Throwable) {
            return $this->errorPage($request, 'invalid_request');
        }
        if ((string) $authRequest->getUser()?->getIdentifier() !== (string) $request->user()?->getAuthIdentifier()) {
            return $this->errorPage($request, 'invalid_request');
        }

        $authRequest->setAuthorizationApproved(false);

        // League answers a denial by throwing access_denied with the validated redirect URI; its response carries the Location with state.
        try {
            $response = $this->convertResponse($this->server->completeAuthorizationRequest($authRequest, $psrResponse));
        } catch (OAuthServerException $e) {
            $response = $this->convertResponse($e->generateHttpResponse($psrResponse));
        }

        $location = (string) $response->headers->get('Location');

        return $location !== '' ? Inertia::location($location) : $this->errorPage($request, 'server_error', 500);
    }
}
