---
phase: 18-mcp-server-oauth-issue-30
plan: 08
subsystem: oauth-authorize
tags: [oauth, consent, pkce, passport]
requirements: [OAUTH-01, OAUTH-03, OAUTH-04]
commits: [5ca36a31, 3cc12455, 2e74ae39]
---

# Phase 18 Plan 08: Authorize, consent backend and grant e-mail Summary

Own `/oauth/authorize` (GET consent, POST approve, DELETE deny) on top of Passport/league: consent always shown, PKCE S256 only, state required, exact redirect match, `resource` check, scope narrowing from the member's ticks, 423 stale gate for finance/health/delete, one active grant per (member, client), grant e-mail on every approval, `oauthReturn` login prop. Commits (all `Refs #30`): 5ca36a31 (task 1), 3cc12455 (task 2), 2e74ae39 (task 3).

## Props contract for 18-10 (as implemented, unchanged from the plan)
- `Oauth/Authorize`: `client {name, platform, redirectHost}`, `modules[]` (order todo, shopping, recipes, wishlist, finance, health; each `{key, sensitive, level, read{scope,default,available}, write{...}}`), `extras {healthDocuments{scope,default,available}, delete{scope,default}}`, `authToken`, `member {name}`, `approveUrl` and `denyUrl` (both `/oauth/authorize`, relative).
- POST body: `auth_token` and `scopes[]` (chosen scopes WITHOUT `mcp:use`, which is always added). DELETE body: `auth_token`.
- Responses to the Inertia XHR: approve and deny return 409 + `X-Inertia-Location` (so a router.post/delete leaves the site); 423 JSON `{error:'confirm_required', methods}` when finance/health/documents/delete is chosen without recent confirmation (staleGate.js replays; the auth token is NOT consumed by 422/423, so replay works); invalid choices (no module scope, delete without a write scope) are a validation error on key `scopes` (Inertia: 302 back with errors; plain JSON: 422). Message keys `oauth.consent.error.no_modules` and `oauth.consent.error.delete_needs_write` are NOT in lang files yet: 18-10 must add them (the page should show its own text per key).
- A wrong/missing/reused `auth_token` or a consent started by another member: 400 `Oauth/Error` code `invalid_request` (also an Inertia page for the XHR).
- `Oauth/Error`: `{code, returnUrl}`; 400 for invalid_client, invalid_redirect, invalid_request; 403 `api_access_required` with `returnUrl` (registered redirect + `error=access_denied` + `state`); `returnUrl` null otherwise. An external redirect for `returnUrl` should be done by the page via a plain anchor (CSP `form-action 'self'` blocks form posts to the client; anchors are fine).
- `Auth/Login` gets boolean `oauthReturn`.

## Planner decisions implemented (P18-39..44) and notes
- Routes as planned (names, throttles, `access:public` GET, `access:api` POST/DELETE).
- P18-40 order differs in one safe respect: client and EXACT redirect URI are checked by us before league runs (league accepts any port for a registered loopback URI, which would break "exact match"), so a missing/unknown client is `invalid_client`, an unregistered or absent `redirect_uri` is `invalid_redirect`, both without any Location. Then response_type, state, S256+challenge, resource, scope are checked by us (redirect with error + state, description "PKCE S256 required" for the PKCE case), then league validates (its redirect-capable errors are forwarded, others become our `invalid_request` page).
- No-scope technique: after league validation, an empty scope list is replaced by `mcp:use` on the AuthorizationRequest that is serialized for approve (`$authRequest->setScopes([new Scope('mcp:use')])`). A given scope must contain `mcp:use` and only names from `ApiScopes::passportScopes()` (`invalid_scope` otherwise).
- Approve checks the auth token WITHOUT consuming it (hash_equals against the session), validates scopes, applies the 423 gate, and only then pulls the request with Passport's trait; also verifies the stored request belongs to the signed-in member.
- Deny: league throws `access_denied` for a denied request; we convert the exception's response Location into `Inertia::location` (Passport's own controller lets Passport render it).
- Redirect error responses are plain 302 via `redirect()->away`; the browser lands on the client with `error`, `error_description` (PKCE only) and `state`.
- Audit `OauthConnected` meta: grant, client, platform, scopes (count), sensitive ('1'/'0'); grant name = profile display name, lifetime unlimited, `token_id` null.
- E-mail: queued (ShouldQueue) notification sent after the grant transaction commits; module names are English words (Todo, Finance...), only the access words are localized (SK/PL are drafts for native review).
- Unplanned small file: `app/Http/Controllers/Oauth/RendersOauthPages.php` (trait shared by the three controllers: error page and redirect building).

## Tests run (all in the fh1808 docker project, down -v)
- Task 1: ConsentTest + tests/Feature/Notifications: 105 passed.
- Task 2: AuthorizeTest + ConsentTest + ApiParityTest: 66 passed; EndpointMatrixTest --filter=oauth: 8 passed.
- Broad: tests/Unit/Arch + tests/Feature/Access + tests/Feature/Oauth: 681 passed (taken while Task 3's test file existed only partly; re-run of the final files below).
- Task 3: LoginReturnTest + tests/Feature/Auth: 99 passed.
- Pint whole repo: PASS (1783 files).
- Not run: full Pest suite, JS tests, the other plans' failing/in-flight tests; no end-to-end exchange of the code at /oauth/token (that is 18-11).

## Verification notes
- Anti-framing: headers come from nginx (`docker/nginx/snippets/security-headers.conf`, no PHP middleware sets them), so the test asserts the snippet carries `frame-ancestors 'none'` and `X-Frame-Options "DENY"` and that the `location ^~ /oauth/` block includes it; a PHP response in the test kernel cannot show them.
- CSRF: in the test kernel the forgery middleware is skipped, so the test switches `app.env` to production for two requests. The app answers a missing token with a redirect to /login (its page-expired handling), not a raw 419; the test asserts the controller is not reached, no grant is created and the consent token is unconsumed. The plan said "419": actual behaviour is the app's existing redirect.
- Matrix rows: `oauth.authorize` is 400 for every role (no client given), approve/deny: guest 302, admin 400 (no consent in session), the five roles without API access 403.
- A child without sign-in is treated as not signed in by the app (302), so consent is never offered (asserted `assertRedirect`, not 403).

## Deviations
- [Rule 2] Exact-match redirect check done by us before league (see above), plus the approve ownership check of the stored request.
- Unplanned trait file (above). `lang` keys for validation messages left to 18-10 (the plan lists lang only for mail).
- Approve returns the validation error as the Inertia redirect-with-errors rather than a bare 422 for X-Inertia requests (framework convention); JSON callers get 422.

## User documentation
User-visible change (consent step, e-mail). UI strings, help tips and manual topics ship in 18-10/18-13 as planned; no `resources/manual/` files touched here. The new e-mail strings are in lang/{en,sk,pl}/mail.php (`api_connected_*`; SK/PL drafts need native review).

## Known Stubs
None in this plan (the Vue pages `Oauth/Authorize` and `Oauth/Error` come from 18-10; pages already existed in the tree when tests ran).

## Threat flags
None beyond the plan's register (T-18-32..38 mitigated and tested; T-18-37 via nginx config assertion).

## Self-Check: PASSED (files exist; commits 5ca36a31, 3cc12455, 2e74ae39 present)
