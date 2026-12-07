---
phase: 18-mcp-server-oauth-issue-30
verified: 2026-12-04T00:00:00Z
status: human_needed
score: 14/14 must-haves verified in code
gaps: []
human_verification:
  - test: "Cloudflare WAF skip rule for /mcp, /oauth/*, /.well-known/*; Bot Fight Mode off or IP Allow rules; no Access app on those paths"
    expected: "ChatGPT and Claude cloud ranges reach the endpoints unchallenged"
    why_human: "Owner dashboard action (documented in docs/ops/server.md lines ~285-293); not verifiable from the codebase. Planned for phase 19."
  - test: "Staging deploy: real OAuth connect from ChatGPT/Claude, refresh after the 2 min access token TTL"
    expected: "Consent shown, tools/list filtered, refresh works"
    why_human: "Real-device acceptance belongs to phase 19"
---

# Phase 18: MCP server + OAuth Verification Report

**Goal:** OAuth 2.1 authorization server, consent, discovery, connected apps and a remote MCP server at /mcp generated from the capability registry, plus ops. Requirements OAUTH-01..05, MCP-01..04, OPS-01.
**Status:** human_needed (code evidence supports all requirements; only owner/ops and real-device items remain, both scheduled for phase 19). Test suite was not rerun (18-15 gate: Pest 5314 green).

## Evidence by requirement and owner decision

| Item | Status | Evidence |
|---|---|---|
| OAUTH-01 PKCE S256 only, state required | VERIFIED | AuthorizeController rejects missing/non-S256 challenge and missing state |
| OAUTH-01 refresh rotation, reuse detection, grace | VERIFIED | app/Oauth/RotatingRefreshTokenRepository.php: rotated_at kept once, 10 s grace (config/oauth.php), after grace revokeChain + audit OauthRefreshReuse; refresh also needs mayUseApi, active grant, kill switch not off |
| Access TTL 60 min prod / 2 min staging | VERIFIED | config/api.php access_token_minutes; Passport::tokensExpireIn in AppServiceProvider |
| OAUTH-02 discovery + 401 WWW-Authenticate | VERIFIED | routes/oauth.php four .well-known routes; McpAuthChallenge; tests DiscoveryTest |
| OAUTH-03 consent defaults, reauth, email | VERIFIED | ConsentScopes DEFAULT_ON = Todo, Shopping, Recipes, Wishlist; finance/health/delete/documents default false; needsReauth gate in ApproveController; ApiConnectedNotification sent in OauthGrantService; consent always shown (no auto-approve) |
| OAUTH-04 exact redirect allowlist, own error page | VERIFIED | RedirectAllowlist (exact + anchored patterns, no userinfo/query/non-ASCII); config platforms chatgpt, claude, loopback; errorPage on own domain |
| Restricted DCR (public only, cap, rate limit, name from config, off switch) | VERIFIED | RegisterController, config oauth.dcr, prune scheduled in routes/console.php, oauth:client commands |
| OAUTH-05 connected apps + revoke, disconnect all | VERIFIED | settings.connected_apps section gated by mayUseApi; ApiTokenService::revokeOauthClient/revokeOauthFor; ledger tests |
| users.api_access permission | VERIFIED | User::mayUseApi (canSignIn and (admin or api_access)); ApiAccessGrantService revokes OAuth grants when turned off; UpdatePermissionsRequest boolean, not a Module case; access:api rule on approve/deny |
| MCP-01 stateless POST, 405 GET/DELETE, origin validation | VERIFIED | routes/mcp.php, McpController, ValidateOrigin, own named routes (no Mcp::web) |
| MCP-02/03 schemas, annotations, structured+text, caps, filtered tools/list | VERIFIED | CapabilityTool (inputSchema/outputSchema, readOnlyHint/destructiveHint, shouldRegister checks scopes + live level + kill switch, max_result_bytes cap); ToolsListSnapshotTest, ToolVisibilityTest |
| MCP-04 idempotency keys / actionable errors | VERIFIED | Idempotency::requiredForMcp = destructive or finance writes; stored per grant+capability+key, 24 h; isError ApiDenied bodies |
| Hard exclusions + health limits | VERIFIED | McpExposure::violation (file, upload, ai throttle, _verify_, _ai_, _consent, health destructive) enforced fail-closed; mcp-exclusions.php lists health deletes, files, AI, verify, batch wizards, bank import; McpParityTest |
| OAuth tokens on both /mcp and /api; runner via rest/mcp | VERIFIED | EnsureApiTokenActive handles oauth grants; CapabilityRunner via from ctx->withVia('mcp'); per-capability limiter in CapabilityTool; OauthOnRestTest, OauthKillSwitchTest |
| No tokens/payloads in logs | VERIFIED (code) | nginx no access log for /mcp, /oauth/, /.well-known/ (laravel-locations.conf 150-170); ThrottleFailedApiAuth keys on IP only; OauthLogLeakTest exists |
| OPS-01 no new container, SW bypass, docs | VERIFIED | swBypass.js and built public/sw.js skip /oauth/, /.well-known/, /api/, /mcp; docs/ops/server.md owner steps; Passport routes ignored, keys secret mount |

## Gaps

None found in code.

## Notes (informational)

- Cloudflare WAF skip / Bot Fight Mode is an owner dashboard action, documented, deferred to phase 19.
- Real-device acceptance, red team, prod keys: phase 19 per CONTEXT.
- Not rerun: full test suite (gate in 18-15 passed).
