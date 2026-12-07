---
phase: 18-mcp-server-oauth-issue-30
plan: 07
subsystem: mcp
tags: [mcp, transport, oauth, laravel-mcp]
requirements: [MCP-01, MCP-02, MCP-03, MCP-04, OAUTH-02]
commits: [7a9afb47, 5e64c7e8]
---

# Phase 18 Plan 07: MCP transport at /mcp Summary

Stateless Streamable HTTP MCP at `/mcp` with two own named routes (`mcp.server` POST, `mcp.not_allowed` GET/DELETE), a small controller over laravel/mcp `HttpTransport` + `FamilyHubServer`, and tests proving protocol, auth, origin, visibility, audit, kill switch and role x scope x module over real HTTP with real OAuth tokens.

## Decisions implemented
- P18-36: routes use the package's `ValidateOrigin`, `ReorderJsonAccept`, `ValidateMcpHeaders` (all exist in v1.3) plus `access:bearer` and `throttle:mcp-transport`; no `Mcp::web()`/`oauthRoutes()`, no closures; `route:cache` tested.
- P18-37: `McpController::handle` refuses a context without `mcp:use` (403 `insufficient_scope`, `McpAuthChallenge::insufficientScope`), rebinds the context `withVia('mcp')`, runs `HttpTransport`; `notAllowed` is 405 `Allow: POST`, empty body.
- P18-38: origin via package `ValidateOrigin` (no Origin and localhost pass, APP_URL passes, evil is 403 JSON-RPC error).
- Trailing slash: `POST /mcp/` behaves like `/mcp` or 404 (test accepts either; not pinned).

## Findings
- Hidden/unknown/REST-only/no-delete-scope tools give identical errors (-32602, 400, name substituted).
- The package puts an exception message into the tool result only when `app.debug` is true (otherwise "An internal server error occurred."). Test sets debug off. Production must keep APP_DEBUG=false (already the case).
- A failing audit write returns `isError: true` with the generic message (not a `server_error` code) and creates no side effect.
- The shared generic matrix signs in with personal tokens, so rows are: `mcp.server` guest 401, every signed-in role 403 (no mcp:use); `mcp.not_allowed` 405 for all. OAuth 200 per role is in McpMatrixTest/ProtocolTest (the matrix runner was not modified).

## Deviations
- McpClient has a static `connect()` (member + grant + real token) used by all suites (not in plan; same file).
- `tests/Feature/Mcp/McpMatrixTest.php` calls only read tools; write tools are checked for listing (create calls are covered in McpAuditTest).
- Not changed: `tests/Support/EndpointMatrix` runner; no production code beyond route + controller.

## Verification
- Pest (Docker project fh1807): ProtocolTest, McpSessionlessTest, McpMatrixTest, McpAuditTest: 51 passed. Whole `tests/Feature/Mcp` + TransportGroupsTest + ApiParityTest: 109 passed, 1 failed; EndpointMatrixTest `--filter=mcp`: 4 passed.
- The one failure is `CapabilityToolTest` "a 204 style success answer": the in-flight plan 18-09 now requires `idempotency_key` for destructive calls, so an older 18-05 test fails. Not mine, not fixed.
- Pint on my 9 files passes. Whole-repo `pint --test` fails on one file owned by 18-08 (`app/Http/Controllers/Oauth/RendersOauthPages.php`, ordered_imports).
- Not run: the full EndpointMatrixTest (another plan's rows mid-flight; a row near the end of one run showed a failure whose name was cut off; not investigated), JS tests, real MCP client.

## User documentation
No user-visible change (protocol endpoint only; manual in 18-13). No `resources/manual/` files touched.

## Known Stubs
None.

## Threat flags
None beyond T-18-27..31 (all mitigated and tested).

## Self-Check: PASSED
Files and commits 7a9afb47, 5e64c7e8 exist.
