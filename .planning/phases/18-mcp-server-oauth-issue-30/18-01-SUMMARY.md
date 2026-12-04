---
phase: 18-mcp-server-oauth-issue-30
plan: 01
subsystem: api
tags: [mcp, oauth, passport, laravel-mcp, middleware, rate-limiting]
requires: [phase 17 sessionless api group, Passport 13.12]
provides: [laravel/mcp v1.3.0, config/oauth.php, mcp:use Passport scope, oauth/mcp/mcp-public groups, McpAuthChallenge, limiters, scripts/docker-test.sh]
affects: [18-06, 18-07, 18-08, 18-11]
key-files:
  created: [config/oauth.php, app/Mcp/McpAuthChallenge.php, routes/oauth.php, routes/mcp.php, scripts/docker-test.sh, tests/Feature/Oauth/TransportGroupsTest.php]
  modified: [composer.json, composer.lock, config/api.php, app/Api/ApiScopes.php, app/Api/ApiDenied.php, app/Providers/AppServiceProvider.php, app/Http/Middleware/NoStoreDynamicResponses.php, bootstrap/app.php, tests/Unit/Api/ApiScopesTest.php, tests/Feature/Api/PassportSpikeTest.php]
completed: 2026-12-04
---

# Phase 18 Plan 01: Transport foundations Summary

laravel/mcp v1.3.0 installed, `mcp:use` registered with Passport only, sessionless `oauth` / `mcp` / `mcp-public` groups with JSON errors and an APP_URL-built `WWW-Authenticate` challenge on `/mcp`, three new limiters, and a teardown-safe test wrapper.

## Commits
- d4fb9ffd feat(18-01): package, config, scope, limiters, wrapper
- 93838568 feat(18-01): groups, JSON errors, /mcp 401 challenge

## Versions and audit
- Lock diff: only `laravel/mcp v1.3.0` and `symfony/yaml v8.1.13` added; `laravel/passport` stays v13.12.0.
- `composer audit`: 27 advisories in 6 pre-existing packages (laravel/framework 14, web-auth/webauthn-lib 6, symfony/mailer 2, symfony/routing 2, symfony/serializer 2, symfony/http-kernel 1). None against laravel/mcp or symfony/yaml. Informational, not fixed (out of scope; the framework ones deserve their own bump).

## Planner decisions P18-01..06 implemented as written
P18-01 staging TTL default 2 min via APP_ENV; P18-02 `ApiScopes::MCP_USE` / `passportScopes()`, `isKnown()` unchanged; P18-03 groups (arrays as in plan; none contains StartSession, EncryptCookies, CSRF, AuthenticateSession, HandleInertiaRequests, SetLocale); P18-04 route names starting `oauth.metadata.` keep their own Cache-Control for 200/304 only; P18-05 limiters (oauth-token keyed by UUID client_id else IP plus per-IP ceiling, oauth-register per IP, mcp-transport per grant id with IP fallback via catching the unbound-context LogicException); P18-06 wrapper with trap on EXIT/INT/TERM, exit code preserved.

## Deviations
1. [Rule 1/3] `app/Api/ApiDenied.php` modified (not in the plan's file list). The framework calls an exception's own `render($request)` BEFORE the registered renderers, so the planned "renderer adds the challenge" never ran for ApiDenied thrown by middleware (RejectNonBearer, EnsureApiTokenActive). `ApiDenied::render()` now takes the optional request and sets `McpAuthChallenge::forRequest()` on 401 for `mcp`/`mcp/*` paths. The bootstrap renderer passes `$request` and covers AuthenticationException the same way.
2. `invalid_token` detection uses `headers->has('Authorization')`, because Passport's guard blanks (does not remove) the header of a refused token.
3. The oauth-path error renderer is a closure inside `withExceptions` (a global function in bootstrap/app.php would redeclare when tests boot the app repeatedly). It also maps league `OAuthServerException` to its own fixed status and error type (no message), which 18-11 can rely on.
4. Test technique: probe routes use PUT/DELETE/PATCH on the real paths `/mcp`, `/oauth/token`, `/oauth/register`, so they cannot collide with the POST routes later plans register; the challenge and JSON rendering decide by path.
5. The `tests/Feature/Oauth/` directory was also being populated by plan 18-02 (OauthSchemaTest, OauthNginxConfigTest); only TransportGroupsTest is mine.

## Verification
- Pest: TransportGroupsTest (13), SessionlessTest, ApiAccessTest, CacheHeadersTest, EndpointMatrixTest, tests/Unit/Api, PassportSpikeTest: 557 passed. ApiScopesTest + PassportSpikeTest + ThrottleTest earlier: 27 passed.
- Pint (whole repo, in Docker): PASS, 1730 files.
- Wrapper: `scripts/docker-test.sh fh1801x sh -c "exit 3"` exits 3 and leaves no containers or volumes; SIGTERM to a running wrapper exits 143 and the project is gone. Docker builds worked normally (no credential-helper workaround needed; image already built).
- Not verified: `route:cache` with the new (empty) route files beyond SessionlessTest's existing route:cache test (it passed); EnsureApiTokenActive still assumes personal-token grants (OAuth grants are later plans).
- Pre-existing parity/matrix state from other plans mid-flight did not fail in my scoped runs.

## User documentation
No user-visible change: transport plumbing only (no manual or help update).

## Known Stubs
`routes/oauth.php` and `routes/mcp.php` are intentionally empty (routes arrive in 18-06, 18-07, 18-11).

## Threat flags
None beyond the plan's register (T-18-01..04, SC mitigated and tested).

## Self-Check: PASSED
Files and commits d4fb9ffd, 93838568 exist.
