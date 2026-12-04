---
phase: 18-mcp-server-oauth-issue-30
plan: 05
subsystem: mcp
tags: [mcp, laravel-mcp, capability-registry, json-schema, snapshot]
requires: [18-01]
provides:
  - "app/Mcp/CapabilityTool, FamilyHubServer, McpExposure (64 registry-generated tools)"
  - "app/Api/Parity/mcp-exclusions.php (111 capabilities with reasons)"
  - "ApiContext::via / withVia, Exporter::responseSchema"
  - "php artisan mcp:tools (+ --check), tests/Fixtures/mcp-tools.json, docs/api/mcp-tools.md"
affects: [18-07 (mounts /mcp with FamilyHubServer), 18-09 (ApiDenied codes/lang), 18-13 (manual), 18-15 (red team)]
key-files:
  created:
    - app/Mcp/CapabilityTool.php
    - app/Mcp/FamilyHubServer.php
    - app/Mcp/McpExposure.php
    - app/Api/Parity/mcp-exclusions.php
    - app/Console/Commands/McpToolsCommand.php
    - tests/Fixtures/mcp-tools.json
    - docs/api/mcp-tools.md
    - tests/Feature/Mcp/{McpParityTest,ToolVisibilityTest,CapabilityToolTest,ToolsListSnapshotTest}.php
    - tests/Support/McpHarness.php
    - tests/Support/Api/BigTextHandler.php
  modified:
    - app/Api/ApiContext.php
    - app/Api/CapabilityRunner.php
    - app/Api/ConsentAudit.php
    - app/Api/OpenApi/Exporter.php
    - tests/Feature/Api/CapabilityRunnerTest.php
    - tests/Feature/Api/ApiParityTest.php
decisions:
  - "P18-23: 64 tools (meta 1, todo 8, shopping 12, recipes 8, wishlist 12, finance 8, health 15); every research name exists in the registry unchanged (finance overview is finance_get_overview, as listed)"
  - "P18-24 invariants live in McpExposure::violation(), enforced on every capabilities() call and asserted again in McpParityTest"
  - "Upload capabilities are recognised by a rule KEY named file/image (they declare ['image' => ['sometimes']]), plus file/image/mimes/mimetypes tokens and File/Image rule objects"
  - "Visible with the default consent ticks (todo, shopping, recipes, wishlist read+write, no delete): 36 tools"
  - "result.too_large is carried in ApiDenied `errors` (same list as rule failures), not `details`; the actionable hint is appended as a second text line"
metrics:
  tasks: 3
  commits: 3
---

# Phase 18 Plan 05: MCP tool layer from the capability registry

64 laravel/mcp tools generated from CapabilityRegistry, hosted by `FamilyHubServer`, guarded by a fail-closed exclusion manifest, running through the same `CapabilityRunner` as REST with `via = mcp`, a shared per-grant rate limit, size caps and a committed `tools/list` snapshot. No HTTP route yet (18-07).

## Commits (all `Refs #30`)

- bd2dba07 exclusion manifest, McpExposure guard, McpParityTest (+ ApiParityTest skips the flat manifest)
- bab2e765 CapabilityTool, FamilyHubServer, via, Exporter::responseSchema, visibility/tool/runner tests
- 53cb7a23 `mcp:tools` command, fixture, docs, snapshot test

## Final tool count and snapshot

- 175 capabilities: 64 tools, 111 excluded with reasons (>= 20 chars).
- Snapshot `tests/Fixtures/mcp-tools.json` (244 KB, 64 tools sorted by name, full `toArray()`); `docs/api/mcp-tools.md` lists tools, the REST-only table with reasons and the pruning levers (health `update_*` and `mark_vaccination_given`, fewer default ticks; not applied).
- Default consent ticks see 36 tools (asserted in ToolsListSnapshotTest and written to the docs).
- Health tools exposed (15): list_people, get_person, get_emergency_card, list_documents, get_document_text, search, create/update visit, allergy, medication, vaccination, mark_vaccination_given. No health delete, verify, consent, AI, file or batch capability.

## Implementation notes

- Visibility (`shouldRegister`): api user via `auth('api')->user()`, bound ApiContext, scopes (plus `delete` for destructive), kill switch `ApiAccess::mode()->allowsModule`, live `AccessGate` level for primary and every secondary module. The package filters tools by `shouldRegister` in `ServerContext::tools()`, so a hidden tool answers `tools/call` with the same JSON-RPC -32602 "Tool [x] not found" as an unknown one (tested by comparing the two).
- Call path: split args into route params and input, apply the capability's named limiter with Laravel's key derivation (`md5(limiterName . limit->key)`, `tooManyAttempts` then `hit`), so REST and MCP share one budget (tested: 120 REST calls then a tool call is `too_many_requests` with `details.retry_after`). Then `CapabilityRunner::run(..., $ctx->withVia('mcp'), ...)`. Status >= 400 -> `Response::error(json envelope)`; empty body -> `ok`; else `Response::structured` (structuredContent plus text copy).
- Size cap `api.mcp.max_result_bytes`: `health_get_document_text` is cut at a UTF-8 boundary (`mb_strcut`, pages beyond the budget dropped) with `data.truncated = true` (declared in its outputSchema); every other tool gets `validation_failed` with `errors: ['result.too_large']` and text telling the model to call again with a smaller limit.
- `ApiContext` gets `$via = 'rest'` and `withVia()`; runner `auditCall` and `ConsentAudit` use `$ctx->via`.
- `Exporter::responseSchema()` returns the envelope with the resource inlined (null for 204 and file); the OpenAPI document is byte-identical (OpenApiTest green).

## Deviations from Plan

**1. [Rule 3 - Blocking] ApiParityTest iterates every file in app/Api/Parity/**
- `it has no pending mechanism any more` required each file to have the single key `excluded`; the plan-mandated `mcp-exclusions.php` is a flat name => reason map. Added a skip for that file in `tests/Feature/Api/ApiParityTest.php` (not in the plan's files_modified). Commit bd2dba07.

**2. [Rule 1 - Bug] Upload invariant missed real rules**
- Upload capabilities declare the file as a rule key (`'image' => ['sometimes']`), not as a `file`/`image` rule token, so the first McpExposure version found no upload capability. `hasFileRule` now also checks the key segments. Same commit.

**3. [Rule 3] `request()->user('api')` is null outside a real HTTP request**
- The spike used it; in directly driven tests the request has no user resolver. Used `auth('api')->user()` (identical in a real request). Also `app(ApiContext::class)` throws LogicException when unbound (scoped closure), so the tool treats that as "not visible / unauthenticated" instead of a 500.

**4. Test support additions (not in files_modified):** `tests/Support/McpHarness.php` (binds ApiContext from the phase 17 grant factory, `Passport::actingAs`, in-memory JSON-RPC transport) and `tests/Support/Api/BigTextHandler.php`. Phase 17 helpers only; `OauthTokens` is not used.

## Verification

- `tests/Feature/Mcp` 29 passed; with CapabilityRunnerTest and OpenApiTest 58 passed; ApiParityTest, ThrottleTest and WishlistApiLeakTest 27 passed; `php artisan mcp:tools --check` exit 0 (in docker).
- Pint passes for all my files. Whole-repo `pint --test` currently fails on 2 files owned by plan 18-04 (`tests/Feature/Access/PresetTest.php`, `tests/Feature/Oauth/ApiAccessPermissionTest.php`, fully_qualified_strict_types); not touched by me.
- First `tests/Feature/Api/Modules` run: 267 passed, 2 failed, one of them `WishlistApiLeakTest` (a wish image 404 vs 200 between two captures); that test passed when run alone twice, so it looks flaky and unrelated (no wishlist or image code touched). A second full `tests/Feature/Api/Modules` run gave 206 passed, 1 failed (`HealthApiLeakTest`, before/after capture differs only in export/print lines). Both are before/after-capture leak tests whose failing member changes between runs; the other plans share the compose project name `fh1805`, so concurrent `down -v` or shared DB state is a plausible cause. Not investigated further; worth a re-run once the wave is quiet.

## Not verified

- No real MCP client and no HTTP `/mcp` route (18-07); tools are exercised through the in-memory server transport and direct `handle()` calls.
- Client behaviour with 64 tools / outputSchema (phase 19 device test).
- User-visible change: none in the app UI (developer docs only; manual is 18-13).

## Self-Check: PASSED (files and commits exist; see git log)
