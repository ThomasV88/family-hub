---
phase: 17-rest-api-tokens-issue-30
plan: 07
subsystem: api
tags: [transport, middleware, throttle, passport, matrix, log-leak]
requires: [17-05, 17-06]
provides: [api middleware group, routes/api.php generated from the registry, CapabilityController, per-token limiters, api_whoami, Bearer matrix rows]
requirements: [API-01, API-02, CAP-01, CAP-03, TOK-03, TOK-05]
metrics:
  commits: [484b0fab, 15c5f3ad]
---

# Phase 17 Plan 07: Sessionless Bearer transport Summary

Bearer-only, sessionless `/api/v1` transport. Routes are generated from `CapabilityRegistry` without closures, every refusal path is checked from the database on each call, throttles are per token, `api_whoami` works end to end and tokens never reach logs. No user-visible change in the web UI (tokens can only be created from 17-08's Settings page; manual and API docs follow in 17-10 and 17-19). No `resources/manual/` file touched.

## The api group (bootstrap/app.php)
Order: ForceJsonAccept, NoStoreDynamicResponses, ThrottleFailedApiAuth, RejectNonBearer, `auth:api`, SetApiLocale, EnsureApiTokenActive, EnsureCapabilityBound. Then per route: `capability` alias and `throttle:api-<class>`. Absent: EncryptCookies, StartSession, CSRF, AuthenticateSession, BlockDisabledSignIn, HandleInertiaRequests, SetLocale, EnsureRouteDeclaresAccess (a test asserts this). Mounted with `Route::middleware('api')->prefix('api')->group(routes/api.php)` in `then:` (no `withRouting(api:)`). EnsureCapabilityBound is both in the group (fail closed for any route) and on generated routes (the matrix rule check looks at route middleware); it checks once per request via a request attribute.

## Files
Middleware in `app/Http/Middleware/Api/` (six), `CapabilityController` (invokable, input from query / JSON / multipart + files, file results streamed `no-store, private`, `attachment`, `nosniff`, 204 without body), `routes/api.php` (one `Route::match`, whereNumber/whereUuid per param), `api-default|sensitive|ai` limiters in AppServiceProvider (grant id key, 429 envelope), `MetaCapabilities` + `WhoAmI` + `WhoAmIResource`.

## Planner decisions implemented
P-03 matrix: rows with `auth => bearer` and `scopes` mint a real token per role through ApiActor (guest sends no header); api.* routes satisfy the access-rule check with `capability`. Row `api.api_whoami` in `tests/Support/EndpointMatrix/api-core.php` (guest 401, all six signed-in roles 200). P-09 throttles as planned (120/min, 60/min, 10/h + 30/day per grant id; failed auth 30/min per IP, refused before any token query, proven by a DB listener).

## Deviations from Plan
1. **[Rule 1] SetApiLocale runs before EnsureApiTokenActive**, not after (plan order). Otherwise `api_disabled` and a disabled-user 401 are rendered in English before the holder's locale is set (found by TokenLifecycleTest, Polish holder).
2. **[Rule 1] `ApiDenied::render()` no longer calls `auth()->user()`** (17-06 file). On a sessionless route that would touch the default web guard; it now uses the current app locale (set by SetApiLocale). `ApiAccessTest` still passes (it uses `body($locale)`).
3. **[Rule 2] `OAuthServerException` is `dontReport`ed.** Passport's guard `report()`s every rejected bearer token; before the change one anonymous garbage token produced a logged exception (the existing 163 MB `storage/logs/laravel.log` is full of them). Refusal is already a 401 counted by the failed-auth limiter. No context filter for `authorization` was needed: the leak test found no header or token in logs or report context.
4. **Exception rendering on /api:** one `Throwable` renderer in `withExceptions` maps ApiDenied, AuthenticationException, AuthorizationException, ModelNotFound, Validation, TooManyRequests and HTTP exceptions to the envelope; everything else (including the failed-audit exception from 17-06) is `server_error` 500 without message. HTTP 405 is rendered as 404 `not_found` (no `method_not_allowed` code exists in the 17-06 vocabulary). `HttpResponseException` (the named limiters) passes through untouched.
5. **CapabilityController resolves `CapabilityRunner` per call** instead of constructor injection: the router keeps one controller instance per route, which froze the scoped kill-switch instance in the test kernel (found when `on` after `off` still answered 403). Harmless in production (new app per request), correct under Octane.
6. Test-kernel artefact handled in tests only: one app serves all requests of a test and the `api` guard caches its user, so tests call `app('auth')->forgetGuards()` / `forgetScopedInstances()` between requests with different tokens or changed settings (`nextRequest()` helper).
7. The log-leak test scans only what the log files gained during the test (byte offsets); scanning whole files read 164 MB of unrelated history (110 s) and matched the word "authorization" in old OAuth messages. The test asserts non-vacuity (the exception was logged) and checks `Bearer `, any `authorization:`/`authorization=>` key, the whole JWT and 20-char windows outside the fixed JWT header.

## Tests
Last combined run: `tests/Feature/Api tests/Feature/Access/EndpointMatrixTest.php tests/Feature/CacheHeadersTest.php tests/Unit/Api tests/Unit/Arch`: 487 passed (3362 assertions). `pint --test` whole repo: PASS (1412 files). Docker project fh1707 removed with `down -v`. New files: SessionlessTest (21 incl. route:cache, no closures, no session row/Set-Cookie, group contents), TokenLifecycleTest (8), ThrottleTest (4), ApiLogLeakTest (3). Full suite not run (17-19).

## Not verified
Behaviour behind real nginx (header logging there is the 17-09 check); real multi-process/Octane use; streaming of `ApiFile` responses and multipart uploads (no capability returns them yet, covered by 17-09+); AI limiter in a live request (only the limit definitions are asserted); `Retry-After` on the failed-auth 429 is asserted, X-RateLimit headers are not.

## Known Stubs
None.

## Threat Flags
None beyond the plan's register (T-17-28 to T-17-34 mitigated and tested).

## Self-Check: PASSED
