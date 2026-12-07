---
phase: 18-mcp-server-oauth-issue-30
plan: 04
subsystem: oauth-grants
tags: [oauth, api_access, revoke, access-rules]
requirements: [OAUTH-05, OAUTH-01, MCP-03]
commits: [c8a137ec, 85622175, "task 3 commit (feat(18-04): per-member API access flag ...)"]
---

# Phase 18 Plan 04: Who may connect and the OAuth grant ledger Summary

OAuth tokens authenticate on REST through their (member, client) grant; all revoke paths (single, disconnect all, demotion, API access off) kill OAuth grants and every access and refresh token; per-member `api_access` is set by the admin in the permissions save; new rules `access:api` and `access:bearer`; `OauthTokens` test helper.

## Planner decisions implemented
P18-15 to P18-22 as planned. Details worth knowing:
- `activeGrantFor(tokenId, ?User, ?clientId)`; middleware reads the client id from `$token->oauth_client_id` (Passport 13 `AccessToken` wrapper property, not `client_id`).
- ApiContext `client` = profile platform (fallback `other`), `personal` for personal tokens. OAuth kind additionally requires `mayUseApi()` (else 401).
- `revokeAll` records `OauthGrantsRevoked` (reason `disconnect_all`) in addition to `ApiTokensRevokedAll` when OAuth rows were included. `revokeConnectedTo` needed no change: OAuth grants have `created_by_id = holder`, and `revokeRow` now handles them.
- `revokeOauthClient` also revokes the (member, client) tokens when no active ledger row exists (returns false then); `$reason` parameter is accepted for the signature but unused (caller audits).
- Members payload keys are `api_access` and `can_connect` (snake_case, as the plan and 18-10 say; the rest of the payload is camelCase).
- Permissions save runs `PermissionService::save` and `ApiAccessGrantService::set` in one transaction so a refused flag (child without sign-in) leaves module levels unchanged. The refusal reuses existing lang key `api.tokens.error.holder` (no new lang strings).
- `OauthTokens::mint` uses Passport's Bridge `AccessTokenRepository` + `CryptKey` on the test key and `ApiActor::settle`; every call gives a fresh token id (simulates refresh).

## Deviations
- [Rule 3] `tests/Feature/Settings/MembersPageTest.php` (not in files_modified) updated: its exact key list for a member row now includes `api_access` and `can_connect`.
- Write scan allows the `'api_access' => 'boolean'` cast mapping in User.php via a regex lookahead; MembersController's read mapping is asserted as the single other mention.
- Another parallel plan's Pint run touched `tests/Support/OauthTokens.php` (import of Lifetime); included in task 3 commit.

## Verification
- Scoped run: `tests/Feature/Oauth tests/Unit/Arch tests/Feature/Access tests/Feature/Settings tests/Feature/StagingSeedTest.php tests/Feature/Api`: 1117 passed (includes other plans' in-flight Oauth tests, which passed at that moment).
- Earlier Task 1 run (OauthOnRestTest, TokenLifecycle, ApiAccess, Sessionless): 46 passed. Task 2 run (OauthLedgerTest, Api/Tokens, ApiAccessPageTest): 79 passed (after adding the provisioner to the test).
- StagingDemoSeedTest ran in the first Task 3 batch (633 passed, 2 failures later fixed and re-run green).
- Pint whole repo: PASS (1758 files).
- Not run: full Pest suite, JS tests (no JS touched), EndpointMatrix completeness (no routes added).

## User documentation
No user-visible change in this plan beyond the backend flag accepted by the permissions save; UI toggle, help tips and manual follow in 18-10 (help) and 18-13 (manual). No `resources/manual/` files touched.

## Known Stubs
None.

## Threat Flags
None beyond the plan's threat model (T-18-12 to T-18-16 mitigated and tested).

## Self-Check: PASSED
Files and commits (c8a137ec, 85622175, task 3 commit) exist.
