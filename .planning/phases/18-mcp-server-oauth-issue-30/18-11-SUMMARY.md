---
phase: 18-mcp-server-oauth-issue-30
plan: 11
subsystem: oauth
tags: [oauth, passport, refresh-rotation, pkce, mcp]
requires: [18-06, 18-07, 18-08]
provides: [oauth.token route, RotatingRefreshTokenRepository, tests/Support/OauthFlow]
key-files:
  created:
    - app/Oauth/RotatingRefreshTokenRepository.php
    - tests/Support/OauthFlow.php
    - tests/Feature/Oauth/TokenTest.php
    - tests/Feature/Oauth/RefreshRotationTest.php
    - tests/Feature/Oauth/FullFlowTest.php
  modified:
    - routes/oauth.php
    - app/Providers/AppServiceProvider.php
    - app/Api/Parity/oauth.php
    - tests/Support/EndpointMatrix/oauth.php
    - scripts/verify-api-cached.sh
completed: 2026-12-04
---

# Phase 18 Plan 11: Token endpoint and rotating refresh tokens Summary

POST /oauth/token on Passport's own AccessTokenController (sessionless, `access:public`, `throttle:oauth-token`), a Bridge RefreshTokenRepository subclass with a 10 s grace window and chain revocation on reuse, and a full end-to-end flow suite for ChatGPT, Claude and loopback clients.

## Decisions implemented

- P18-58: route `oauth.token` -> `AccessTokenController@issueToken` (the method name is the same in Passport 13). It needs no session. Passport's controller renders league errors itself, so error bodies carry league's `error`, `error_description` and a static `hint` (no input values echoed; verified for a bogus code) instead of the bare `{"error"}` of our renderer. Non-league failures (405, 429) still go through our renderer.
- P18-59: `RotatingRefreshTokenRepository` bound in `AppServiceProvider::register()`. `revokeRefreshToken` sets `revoked` + `rotated_at` only `where rotated_at is null` (retries cannot extend the grace). `isRefreshTokenRevoked`: missing row or access token -> true; not revoked -> `mayRefresh()`; revoked without `rotated_at` -> true (no audit); within `oauth.refresh_grace_seconds` -> `mayRefresh()`; older -> transaction: `ApiTokenService::revokeOauthClient(user, client, 'refresh_reuse')` + audit `OauthRefreshReuse` (grant id, client id; only when a grant was still active), return true.
- `mayRefresh()` (added beyond the plan text, per the task constraints): the member must pass `mayUseApi()`, the kill switch must not be Off, and an active OAuth grant must exist. Otherwise `invalid_grant`. The refresh token stays unrevoked, so switching the kill switch back on lets refresh work again.
- P18-60: TTL tests set `api.access_token_minutes` to 2 and 60, call `Passport::tokensExpireIn(...)` exactly as the provider does and `forgetInstance(AuthorizationServer::class)`; assert `expires_in` 120 / 3600 and the JWT exp-iat.
- Limiters were already defined in 18-02/18-06 (`oauth-token`: per client_id UUID plus per-IP ceiling); tests cover both, the per-IP one with fresh random UUIDs.

## Tests run (scripts/docker-test.sh, project fh1811, down -v)

- `tests/Feature/Oauth tests/Feature/Mcp tests/Feature/Api/PassportSpikeTest.php tests/Feature/Access/EndpointMatrixTest.php tests/Feature/Api/ApiParityTest.php`: 753 passed.
- `bash scripts/verify-api-cached.sh` (route:cache + config:cache; I added the three new test files to its pest line): 441 passed.
- Pint on the whole repo: PASS.
- A first combined run showed 3 failures that I did not capture by name (the run was piped through tail); the identical set passed on the rerun after Pint auto-formatting only. Probably timing (the < 2 s per-request assertions in FullFlowTest or the clock) but not confirmed. Not reproduced.

## Deviations from plan

- [Rule 2] `mayRefresh()` checks (mayUseApi, kill switch, active grant) added in the repository for the refresh-time requirements.
- Test-helper details: `OauthFlow` resets the default guard to `web` before the browser steps, because a prior `/mcp` call leaves the `api` guard as default; it unwraps Pest's `test()` proxy for `OauthAuthorize::approve`.
- Observed league behaviours asserted as-is: a code of another client gives `invalid_request` (not invalid_grant); a garbage refresh token gives `invalid_grant`; password/client_credentials give `unsupported_grant_type`/`unauthorized_client`/`invalid_client`.
- `scripts/verify-api-cached.sh` extended with the new oauth test files (not in the plan's files_modified).

## User-visible change

No user-visible change (protocol endpoint only); no manual or help text touched.

## Not verified

- Behaviour against real ChatGPT/Claude clients; the JSON-body token request is tested, but no real client sent it.
- Concurrency of simultaneous refreshes (two in-flight requests with the same token) was not stress-tested; the grace logic relies on the DB row state only.
- Plan 18-12 files in the tree were left alone; the full phase-wide parity/matrix suites were not run beyond the filters above.

## Self-Check: PASSED

Files exist, commits 1c0d427b, 7eda794e, 7f6798c5 exist.
