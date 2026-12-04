<?php

namespace App\Http\Controllers\Oauth;

use App\Api\ApiScopes;
use App\Models\User;
use App\Oauth\ClientRegistry;
use App\Oauth\ConsentScopes;
use App\Oauth\RedirectAllowlist;
use App\Security\SafeIntended;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\User as BridgeUser;
use Laravel\Passport\ClientRepository;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /oauth/authorize. Our own controller instead of Passport's stock one, which auto-approves a repeat connection
 * (it skips consent for an already granted client) and accepts PKCE `plain`. Here consent is ALWAYS shown, only S256 is accepted, `state` is required,
 * redirect URIs match exactly and `resource` must be this server's /mcp.
 */
class AuthorizeController
{
    use RendersOauthPages;

    public function __construct(
        private readonly AuthorizationServer $server,
        private readonly ClientRepository $clients,
        private readonly ClientRegistry $registry,
    ) {}

    public function __invoke(Request $request, ServerRequestInterface $psrRequest): Response
    {
        $query = $request->query();
        $str = fn (string $key): ?string => is_string($query[$key] ?? null) ? $query[$key] : null;

        // (1) Client and EXACT redirect URI first: until both are proven, nothing may redirect anywhere.
        $clientId = $str('client_id');
        $client = $clientId !== null && $clientId !== '' ? $this->clients->findActive($clientId) : null;
        if ($client === null) {
            return $this->errorPage($request, 'invalid_client');
        }
        $redirect = $str('redirect_uri');
        if ($redirect === null || ! in_array($redirect, (array) $client->redirect_uris, true)) {
            return $this->errorPage($request, 'invalid_redirect');
        }

        // (2) Everything else answers to the validated redirect URI.
        $state = $str('state');
        $fail = fn (string $error, ?string $description = null) => redirect()->away($this->withParams($redirect, [
            'error' => $error, 'error_description' => $description, 'state' => $state,
        ]));

        if ($str('response_type') !== 'code') {
            return $fail('unsupported_response_type');
        }
        if ($state === null || $state === '') {
            return $fail('invalid_request', 'state required');
        }
        if ($str('code_challenge') === null || $str('code_challenge') === '' || $str('code_challenge_method') !== 'S256') {
            return $fail('invalid_request', 'PKCE S256 required');
        }
        $resource = $str('resource');
        if ($resource !== null && rtrim($resource, '/') !== rtrim(config('app.url').config('oauth.resource_path'), '/')) {
            return $fail('invalid_target', 'unknown resource');
        }
        $requested = preg_split('/[ ]+/', trim((string) $str('scope')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($requested !== [] && (! in_array(ApiScopes::MCP_USE, $requested, true) || array_diff($requested, array_keys(ApiScopes::passportScopes())) !== [])) {
            return $fail('invalid_scope');
        }

        try {
            $authRequest = $this->server->validateAuthorizationRequest($psrRequest);
        } catch (OAuthServerException $e) {
            return $e->hasRedirect() ? $fail($e->getErrorType(), $e->getHint()) : $this->errorPage($request, 'invalid_request');
        }
        // A request without a scope parameter means `mcp:use` (MCP clients may omit it). Set on the request that is stored for approve.
        if ($requested === []) {
            $authRequest->setScopes([new Scope(ApiScopes::MCP_USE)]);
        }

        // (3) A guest signs in first and comes back to exactly this URL.
        $user = $request->user();
        if (! $user instanceof User) {
            SafeIntended::remember($request, $request->getRequestUri());

            return redirect()->route('login');
        }

        // (4) Only members the family admin allowed may connect an assistant.
        if (! $user->mayUseApi()) {
            return $this->errorPage($request, 'api_access_required', 403, $this->withParams($redirect, ['error' => 'access_denied', 'state' => $state]));
        }

        // (5) Consent is ALWAYS shown. Same session keys as Passport's own controller (vendor/laravel/passport/src/Http/Controllers/AuthorizationController.php),
        // so its RetrievesAuthRequestFromSession trait works in approve and deny. Existing tokens are never consulted.
        $authRequest->setUser(new BridgeUser($user->getAuthIdentifier()));
        $request->session()->put('authToken', $authToken = Str::random());
        $request->session()->put('authRequest', serialize($authRequest));

        $profile = $this->registry->profileFor((string) $client->getKey());
        $catalogue = ConsentScopes::catalogue($user);

        return Inertia::render('Oauth/Authorize', [
            'client' => [
                'name' => $profile?->display_name ?? mb_substr((string) $client->name, 0, 60),
                'platform' => $profile?->platform ?? 'other',
                'redirectHost' => RedirectAllowlist::hostOf($redirect),
            ],
            'modules' => $catalogue['modules'],
            'extras' => $catalogue['extras'],
            'authToken' => $authToken,
            'member' => ['name' => $user->name],
            'approveUrl' => route('oauth.authorize.approve', [], false),
            'denyUrl' => route('oauth.authorize.deny', [], false),
        ])->toResponse($request);
    }
}
