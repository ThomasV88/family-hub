<?php

use App\Api\ApiDenied;
use App\Http\Middleware\Api\EnsureApiTokenActive;
use App\Http\Middleware\Api\EnsureCapabilityBound;
use App\Http\Middleware\Api\ForceJsonAccept;
use App\Http\Middleware\Api\RejectNonBearer;
use App\Http\Middleware\Api\SetApiLocale;
use App\Http\Middleware\Api\ThrottleFailedApiAuth;
use App\Http\Middleware\BlockDisabledSignIn;
use App\Http\Middleware\EnsureRouteDeclaresAccess;
use App\Http\Middleware\GuardTwoFactorRoutes;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandleSharedLinkInertiaRequests;
use App\Http\Middleware\NoIndex;
use App\Http\Middleware\NoReferrer;
use App\Http\Middleware\NoStoreDynamicResponses;
use App\Http\Middleware\RequireAccess;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetSharedLinkLocale;
use App\Http\Middleware\ThrottleAuthRoutes;
use App\Medical\ScrubbedQueryReport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use League\OAuth2\Server\Exception\OAuthServerException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // The public shopping links. They must stay sessionless: under the web group StartSession would write the
            // plaintext URL (the token) into sessions.payload as `_previous.url`.
            Route::middleware('shared-link')->group(base_path('routes/shared-link.php'));
            // The REST API: Bearer tokens only, sessionless. Mounted here (not withRouting(api:)) so the framework's
            // default api middleware and a second registration never apply.
            Route::middleware('api')->prefix('api')->group(base_path('routes/api.php'));
            // OAuth discovery, registration and token endpoints (sessionless, JSON). The authorize/consent routes are web routes.
            Route::middleware('oauth')->group(base_path('routes/oauth.php'));
            // The MCP transport. No group here: each route picks `mcp` or `mcp-public` itself.
            Route::group([], base_path('routes/mcp.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: [
            // Only the nginx container on the compose network (private ranges) may set forwarded headers;
            // nginx overwrites all of them, so client values never reach PHP.
            '127.0.0.1',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
        ]);
        // The theme cookie is written by JS (plain value) and allowlisted server-side in ThemePreference.
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/');
        $middleware->authenticateSessions();
        $middleware->encryptCookies(except: ['fh_theme']);
        $middleware->alias([
            'access' => RequireAccess::class,
            'no-referrer' => NoReferrer::class,
            'noindex' => NoIndex::class,
            'capability' => EnsureCapabilityBound::class,
        ]);
        // The REST API group. Deliberately absent: EncryptCookies, StartSession, CSRF, AuthenticateSession,
        // BlockDisabledSignIn (EnsureApiTokenActive checks canSignIn instead), HandleInertiaRequests, SetLocale and
        // EnsureRouteDeclaresAccess (EnsureCapabilityBound is the fail-closed rule). RejectNonBearer runs before the guard
        // so a session or laravel_token cookie can never authenticate. The per-route throttle follows the group.
        $middleware->group('api', [
            ForceJsonAccept::class,
            NoStoreDynamicResponses::class,
            ThrottleFailedApiAuth::class,
            RejectNonBearer::class,
            'auth:api',
            SetApiLocale::class,
            EnsureApiTokenActive::class,
            EnsureCapabilityBound::class,
        ]);
        // The OAuth endpoints (discovery, registration, token) and the MCP transport. Deliberately absent from all three
        // groups: EncryptCookies, StartSession, ShareErrorsFromSession, CSRF, AuthenticateSession, BlockDisabledSignIn,
        // HandleInertiaRequests and SetLocale, so nothing here sets a cookie, reads a session or renders HTML.
        // `oauth` is anonymous (server-to-server callers). `mcp` is bearer-only like `api`; its 401 carries the
        // resource_metadata challenge. `mcp-public` is for the unauthenticated 405 answers on /mcp.
        $middleware->group('oauth', [
            ForceJsonAccept::class,
            NoStoreDynamicResponses::class,
            EnsureRouteDeclaresAccess::class,
        ]);
        $middleware->group('mcp', [
            ForceJsonAccept::class,
            NoStoreDynamicResponses::class,
            ThrottleFailedApiAuth::class,
            RejectNonBearer::class,
            'auth:api',
            SetApiLocale::class,
            EnsureApiTokenActive::class,
            EnsureRouteDeclaresAccess::class,
        ]);
        $middleware->group('mcp-public', [
            ForceJsonAccept::class,
            NoStoreDynamicResponses::class,
            EnsureRouteDeclaresAccess::class,
        ]);
        // Deliberately without StartSession, ShareErrorsFromSession, AddQueuedCookiesToResponse, CSRF, AuthenticateSession,
        // BlockDisabledSignIn and HandleInertiaRequests: no session, no cookie, no signed-in user on /s/ (cookies are only
        // decrypted to read the `locale` cookie). There is no CSRF cookie to ride, the unguessable token is the credential.
        $middleware->group('shared-link', [
            EncryptCookies::class,
            SubstituteBindings::class,
            NoStoreDynamicResponses::class,
            SetSharedLinkLocale::class,
            HandleSharedLinkInertiaRequests::class,
            EnsureRouteDeclaresAccess::class,
        ]);
        // NoStoreDynamicResponses is first so it wraps every later middleware: refusals produced by the access
        // rules (403, 423, redirects) must be no-store as well.
        $middleware->web(append: [
            NoStoreDynamicResponses::class,
            SetLocale::class,
            BlockDisabledSignIn::class,
            HandleInertiaRequests::class,
            EnsureRouteDeclaresAccess::class,
            ThrottleAuthRoutes::class,
            GuardTwoFactorRoutes::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'mcp', 'mcp/*', 'oauth/token', 'oauth/register', '.well-known/*') || $request->expectsJson(),
        );

        // Passport's guard report()s every rejected bearer token. That is anonymous input: it would flood the log, and the
        // refusal is already a 401 that the failed-auth limiter counts.
        $exceptions->dontReport(OAuthServerException::class);

        // A QueryException carries the SQL with its bound values; for medical_* tables that is medical content.
        $exceptions->reportable(fn (QueryException $e) => ScrubbedQueryReport::handle($e) ? false : null);

        /** A fixed RFC 6749 style error for the sessionless OAuth paths. Never echoes a message, a trace or an input value. */
        $oauthError = function (Throwable $e): JsonResponse {
            $headers = [];
            if ($e instanceof OAuthServerException) {
                [$status, $error] = [$e->getHttpStatusCode(), $e->getErrorType()];
            } elseif ($e instanceof ValidationException) {
                [$status, $error] = [400, 'invalid_request'];
            } elseif ($e instanceof AuthenticationException) {
                [$status, $error] = [401, 'invalid_client'];
            } elseif ($e instanceof TooManyRequestsHttpException) {
                [$status, $error] = [429, 'temporarily_unavailable'];
                $headers = array_intersect_key($e->getHeaders(), ['Retry-After' => 1]);
            } elseif ($e instanceof ModelNotFoundException) {
                [$status, $error] = [404, 'invalid_request'];
            } elseif ($e instanceof HttpExceptionInterface && $e->getStatusCode() >= 400 && $e->getStatusCode() < 500) {
                [$status, $error] = [$e->getStatusCode(), $e->getStatusCode() === 429 ? 'temporarily_unavailable' : 'invalid_request'];
                $headers = array_intersect_key($e->getHeaders(), ['Allow' => 1, 'Retry-After' => 1]);
            } else {
                [$status, $error] = [500, 'server_error'];
            }

            return response()->json(['error' => $error], $status, $headers);
        };

        // Every failure on /api is a stable JSON envelope (code + localized message). Never the exception message, a trace
        // or the request: an uncaught exception (including a failed audit write) is `server_error` 500.
        $exceptions->render(function (Throwable $e, Request $request) use ($oauthError) {
            // A ready response (the named limiters answer through HttpResponseException) is already an envelope.
            if ($e instanceof HttpResponseException) {
                return null;
            }

            // The sessionless OAuth endpoints answer RFC 6749 style {"error": code}; never the exception message.
            if ($request->is('oauth/token', 'oauth/register', '.well-known/*')) {
                return $oauthError($e);
            }

            // `mcp` paths render like `api`: the 401 challenge is added by ApiDenied::render() (McpAuthChallenge).
            if (! $request->is('api/*', 'mcp', 'mcp/*')) {
                return null;
            }

            $denied = match (true) {
                $e instanceof ApiDenied => $e,
                $e instanceof AuthenticationException => new ApiDenied('unauthenticated', ['WWW-Authenticate' => 'Bearer']),
                $e instanceof AuthorizationException => new ApiDenied('forbidden'),
                $e instanceof ModelNotFoundException => new ApiDenied('not_found'),
                $e instanceof ValidationException => new ApiDenied('validation_failed'),
                $e instanceof TooManyRequestsHttpException => new ApiDenied('too_many_requests', array_intersect_key($e->getHeaders(), ['Retry-After' => 1])),
                $e instanceof HttpExceptionInterface => new ApiDenied(
                    [401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not_found', 405 => 'not_found', 409 => 'conflict', 422 => 'validation_failed', 423 => 'locked', 429 => 'too_many_requests'][$e->getStatusCode()] ?? 'server_error',
                ),
                default => new ApiDenied('server_error'),
            };

            return $denied->render($request);
        });

        $forbidden = fn (Request $request) => Inertia::render('Errors/Forbidden')->toResponse($request)->setStatusCode(403);

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($forbidden) {
            // Expired CSRF token (419, prepared from TokenMismatchException): back to login with a clear message.
            if ($e->getStatusCode() === 419 && ! ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return redirect('/login')->with('status', 'session_ended');
            }

            if ($e->getStatusCode() === 403 && ! $request->is('api/*') && ! ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return $forbidden($request);
            }

            return null;
        });
        $exceptions->render(function (AuthorizationException $e, Request $request) use ($forbidden) {
            if (! $request->is('api/*') && ! ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return $forbidden($request);
            }

            return null;
        });
    })->create();
