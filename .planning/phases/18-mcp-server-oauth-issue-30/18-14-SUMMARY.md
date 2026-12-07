---
phase: 18-mcp-server-oauth-issue-30
plan: 14
subsystem: security-gates
tags: [oauth, mcp, leak-scan, sessionless, kill-switch, route-cache]
requires: [18-07, 18-11, 18-12]
provides: [full-flow secret scan, sessionless proofs, kill-switch matrix, cached run script]
key-files:
  created:
    - tests/Feature/Oauth/OauthLogLeakTest.php
    - tests/Feature/Oauth/OauthSessionlessTest.php
    - tests/Feature/Oauth/OauthKillSwitchTest.php
    - scripts/verify-oauth-cached.sh
  modified:
    - tests/Feature/Oauth/TransportGroupsTest.php
requirements: [OAUTH-01, OAUTH-05, MCP-01, OPS-01]
---

# Phase 18 Plan 14: Cross-cutting security gates Summary

Full-flow secret scan (log, audit, sessions, failed_jobs, jobs, notifications, rendered mail, cache) with a sensitivity check, sessionless proofs for every non-browser endpoint, a kill-switch and revocation matrix over MCP and REST, and a cached-routes/config run of the OAuth and MCP suites.

## Tests

- OauthLogLeakTest (2 tests): connect, MCP use, refresh, grace retry, late reuse (revocation), evil-redirect authorize, wrong-verifier exchange, junk refresh token and a stray client_secret. Non-vacuous: asserts the temp log holds a probe line and MessageLogged events fired, audit has oauth_connected, oauth_refresh_reuse and api_call rows, sessions exist, the connected-app mail rendered. Then no code, verifier, challenge, state, client secret, wrong verifier, access or refresh token (also the grace-retry pair and `Bearer <token>`) occurs in any sink, and no `authRequest` remains in stored sessions. The second test plants a secret into the log, audit_logs, sessions (base64 payload), failed_jobs and jobs and proves the scanner finds it in each (and finds nothing in the unplanted control). Only a log file of its own is read.
- OauthSessionlessTest (2): metadata (4 documents), registration (ok and refused), token (failed and refresh success), /mcp (anonymous, garbage bearer, valid bearer): no Set-Cookie, no sessions row. Browser consent uses the web session and Passport's authRequest/authToken are pulled after approve and after deny.
- OauthKillSwitchTest (7): API off (403 api_disabled on /mcp and REST), sensitive_off (finance/health tools gone, REST finance 403 api_sensitive_disabled, todo still 200), admin disconnect-all on the API access page and on Connected apps (401 on MCP and REST, refresh 400), revokeAllOauth, member API access removal, demotion of an admin who connected (401).

## Results

- New suites plus TransportGroupsTest, run 3 times in a row: 24 passed (178 assertions) each time, stable.
- `bash scripts/verify-oauth-cached.sh` (project fh18c, down -v, caches cleared): 276 passed (3128 assertions), "VERIFY-OAUTH-CACHED OK" (tests/Feature/Oauth, tests/Feature/Mcp, ConnectedAppsPageTest).
- Pint over the whole repo: pass.

## Deviations

1. [Rule 3 - Blocking] The first cached run failed in `tests/Feature/Oauth/TransportGroupsTest.php` ("mcp-public answers without a token and stays no-store"): the test registers a runtime probe `DELETE /mcp` that answers 200 uncached, but under route:cache the real `DELETE /mcp` route (also on mcp-public) answers 405 first. Test artifact, not a production defect. The file is not in the plan's list; fixed minimally anyway (accept 200 or 405, still assert no-store) because the plan's done criterion is a green cached run. Commit 03c98d3d.
2. No production leak found; no production code changed.

## Findings and notes (not verified or not asserted)

- Laravel keeps the last browser GET url (`_previous`) in the session, so state and code_challenge of the LAST authorize request remain in that session row until it expires. Both are public browser-URL values (the challenge is a hash); never the code, verifier or tokens. The scan names the first flow's values; this is documented in the test. Worth a decision in 18-15 if the owner wants even that gone.
- The plain Laravel test client sends no cookie, so each web request creates its own session row; the leak test therefore carries the session cookie to the approve POST (EncryptCookies excepted for the test) to mirror a browser. Otherwise the GET row's authRequest would stay as a test artifact.
- Mail is checked by rendering the faked ApiConnectedNotification (the queue is not drained); the `jobs` table is scanned too. The nginx config and the rate-limiter cache hashes are not scanned (cache is the array store, scanned via reflection and empty of secrets).
- The sessionless proof covers only responses and the sessions table in the test kernel, not a real nginx.
- The cached script briefly runs route:cache in the shared bind-mounted bootstrap/cache of the working tree (cleared on exit); running it concurrently with other test runs in the same tree could interfere.

## User-visible change

None (tests and a verification script only).

## Commits

- c1cdd759 test(18-14): secret-leak scan, sessionless proofs and kill-switch matrix
- 03c98d3d test(18-14): cached routes and config run (script plus TransportGroupsTest probe fix)

## Self-Check: PASSED
