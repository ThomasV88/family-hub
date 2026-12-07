---
phase: 18-mcp-server-oauth-issue-30
plan: 06
subsystem: oauth
tags: [oauth, dcr, discovery, passport]
requires: ["18-01", "18-02"]
provides: [oauth discovery metadata, restricted DCR, ClientRegistry, oauth:client:create, oauth:prune-clients]
key-files:
  created: [app/Oauth/RedirectAllowlist.php, app/Oauth/ClientRegistry.php, app/Http/Controllers/Oauth/MetadataController.php, app/Http/Controllers/Oauth/RegisterController.php, app/Console/Commands/OauthClientCreateCommand.php, app/Console/Commands/OauthPruneClientsCommand.php, tests/Support/EndpointMatrix/oauth.php]
  modified: [routes/oauth.php, routes/console.php, app/Api/Parity/oauth.php]
requirements: [OAUTH-02, OAUTH-04, OAUTH-01]
---

# Phase 18 Plan 06: Discovery and restricted DCR Summary

Four metadata routes plus `POST /oauth/register` with exact-match redirect allowlist, public clients only, caps and pruning. Commit bf3bc7df (`Refs #30`).

## Decisions (P18-31..35 implemented as planned)
- Route names as planned; metadata built from `config('app.url')`; `Cache-Control: public, max-age=300`; no cookie.
- Both tasks went into one commit (code and tests were written together).
- `RedirectAllowlist` rejects non-printable-ASCII (so a trailing newline cannot slip past `$`), userinfo, query/fragment (except exact entries), ports above 65535; case-sensitive.
- Pending clients = DCR profiles with no `api_grants` row and no `oauth_access_tokens` row (`ClientRegistry::pending()`); prune uses the same query, deletes auth codes + client (profile cascades), never younger than the grace period.
- `oauth:client:create` for `other` requires `--name` and only accepts https URIs; also writes the audit event (source manual). Prune scheduled `everyTenMinutes()->withoutOverlapping()` as `oauth-prune-clients`.
- Wrong content type / non-object body / non-`none` auth method -> 400 `invalid_client_metadata`; missing/empty/off-list URIs -> 400 `invalid_redirect_uri`. Caps return 429 with Retry-After derived from the oldest counted client (1..3600).

## Residual risk (documented)
An attacker using many IPs can fill the pending cap (100) and block new registrations for up to about an hour (until pruning); the per-IP limiter bounds one source. Mitigation: owner switches `OAUTH_DCR_ENABLED=false` and pre-registers via `oauth:client:create`. The cap check is not atomic (concurrent requests can overshoot slightly).

## Tests
- Passed (66): tests/Unit/Oauth, DiscoveryTest, RegistrationTest, ClientCommandsTest, TransportGroupsTest.
- EndpointMatrixTest + ApiParityTest: 474 passed, 1 failed. The failure is `ApiParityTest` "has no pending mechanism any more" (line 65), which reads another plan's `app/Api/Parity/*` file shape (mcp-exclusions, plan 18-05 in flight); not caused by this plan, not fixed. My five matrix rows and parity exclusions passed.
- Pint: my files clean. `pint --test` over the whole repo currently reports other in-flight plans' files (PresetTest, CapabilityRunnerTest, CapabilityToolTest, ApiAccessPermissionTest); my earlier `pint` run also auto-reformatted app/Mcp/CapabilityTool.php and tests/Support/OauthTokens.php (uncommitted, other plans' files; formatting only).

## Deviations
None of substance. Matrix row for `oauth.register` sends a form body and expects 400 for every role (success paths are in RegistrationTest).

## Manual / help
No user-visible change in the app UI (protocol endpoints only; consent screen is 18-08/18-10), so no manual or help topic touched.

## Not verified
No live check against ChatGPT/Claude; atomicity of caps under concurrency.

## Self-Check: PASSED (files exist, commit bf3bc7df present)
