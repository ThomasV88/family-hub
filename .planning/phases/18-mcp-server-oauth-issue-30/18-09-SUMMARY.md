---
phase: 18-mcp-server-oauth-issue-30
plan: 09
subsystem: api
tags: [idempotency, mcp, rest, openapi]
requires: [18-05, 18-06]
provides: [idempotency keys for write capabilities, required over MCP for destructive and finance writes]
key-files:
  created: [app/Api/Idempotency.php, app/Models/ApiIdempotencyKey.php, database/migrations/2026_12_05_000005_create_api_idempotency_keys_table.php, tests/Feature/Api/IdempotencyTest.php, tests/Feature/Mcp/McpIdempotencyTest.php]
  modified: [app/Api/CapabilityRunner.php, app/Api/ApiDenied.php, app/Http/Controllers/Api/CapabilityController.php, app/Mcp/CapabilityTool.php, app/Api/OpenApi/Exporter.php, app/Console/Commands/McpToolsCommand.php, docs/api/openapi.json, docs/api/mcp-tools.md, tests/Fixtures/mcp-tools.json, lang/{en,sk,pl}/api.php, routes/console.php, tests/Feature/Mcp/CapabilityToolTest.php]
requirements-completed: [MCP-04]
completed: 2026-12-04
---

# Phase 18 Plan 09: Idempotency keys Summary

One-liner: idempotency keys (encrypted 24 h store per grant and capability, runner claim/replay, REST `Idempotency-Key` header, MCP `idempotency_key` argument required for destructive and finance writes).

## Commits
- 3076ecb2 storage, service, error codes, runner and REST header wiring
- 58c6041b MCP tool argument, OpenAPI header and 409, docs column, regenerated snapshot

## Behaviour
- Policy: `Idempotency::required` = via mcp AND accepted AND (destructive OR finance write). `accepted` = not read-only, not file response, no file/image/mimes/mimetypes/extensions rule (uploads never use the store; key ignored).
- Runner order: after validation; missing required key or bad format gives 422 `validation_failed` (`idempotency_key.required` / `.format`, audit `invalid`); then claim (insertOrIgnore + select for update in a transaction); conflict (409), in progress (409 + Retry-After 2), replay (audit `replayed`, stored status and body, handler not run). Claim released on refusal, handler exception, or any exception from claim/audit (rethrown, fail closed). If storing the result fails after the handler ran, the claim stays (retry gets in_progress rather than running twice).
- Rows older than 24 h are deleted on claim and pruned daily (`api-idempotency-prune`). Response column `encrypted` cast and hidden.
- The key never reaches audit meta or capability validation (removed from MCP arguments before the runner; REST header).

## Deviations
- [Rule 3] Existing `CapabilityToolTest` "204 style success" called `todo_delete_task` without key; now requires one, test updated to pass a key.
- `Idempotency::requiredForMcp` added (policy without a ctx) so schema, docs and runner share one rule; `required()` wraps it.
- An in-progress row left by a crashed process blocks that key until the 24 h expiry (accepted, safer than risking a double run).
- Pint (whole repo, auto-fix run once) also reordered imports in 18-07's `tests/Feature/Mcp/McpAuditTest.php` (uncommitted, theirs to commit).

## Verification
- Pest: tests/Feature/Api + tests/Feature/Mcp + tests/Feature/Oauth ran 563 passed, 1 failed (the CapabilityToolTest above, fixed); afterwards CapabilityToolTest, McpIdempotencyTest, IdempotencyTest rerun green. `pint --test` pass (1782 files), `mcp:tools --check` and `api:openapi --check` pass.
- Not verified: HTTP /mcp path (18-07's client), the final full-suite run after the fix, concurrency race with real parallel requests (only the in-progress state is tested via a forced row).

## User-visible / docs
- No app UI change; API docs changed (openapi.json, mcp-tools.md). No `resources/manual/` file touched; the "using the API" manual mention of the header is for 18-13. SK/PL error messages are drafts for native review.

## Known Stubs
None.

## Self-Check: PASSED
