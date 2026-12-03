---
phase: 17-rest-api-tokens-issue-30
plan: 18
subsystem: api
tags: [openapi, registry, settings]
requirements: [API-06, CAP-01]
key-files:
  created: [app/Api/OpenApi/Exporter.php, app/Api/OpenApi/RuleMapper.php, app/Console/Commands/ExportOpenApi.php, docs/api/openapi.json, tests/Feature/Api/OpenApiTest.php]
  modified: [app/Http/Controllers/Settings/ApiAccessController.php, routes/web/settings-api.php, app/Api/Parity/core.php, tests/Support/EndpointMatrix/settings-api.php, resources/js/Pages/Settings/ApiAccess.vue, lang/en.json, lang/sk.json, lang/pl.json]
completed: 2026-12-04
---

# Phase 17 Plan 18: OpenAPI from the registry Summary

OpenAPI 3.1 description generated in-house from the capability registry (130 operations, 93 paths, 27 resource schemas), committed as `docs/api/openapi.json`, drift-checked, and downloadable by the administrator from Settings > API access.

## Commits
- 79ad6ed7 exporter, rule mapper, command, committed JSON, tests
- bddec3ea admin download route, matrix row, parity exclusion, link, strings

## Decisions (P-11)
- No package. `php artisan api:openapi` writes the file, `--check` exits 1 with a short summary when it differs. Output is deterministic (registry order, pretty JSON).
- Operation: operationId = capability name, path under server `/api/v1`, bearer security listing the required scopes (delete included for destructive), `x-scopes`, `x-required-level`, `x-read-only`, `x-destructive`, `x-sensitive`, `x-throttle` (class name only, no numbers), query parameters (GET) or JSON/multipart body from rules, response schema from the resource (list = `{data[], next_cursor}` when the capability has a `limit` rule, otherwise `{data}`), error envelope with the stable codes, shared 401/403/404/422/429 responses.
- Download: `GET /settings/api-access/openapi.json` (`settings.api_access.openapi`, `access:admin`, throttle 30/min, attachment, no-store, nosniff), 404 if the file is missing.
- Manual: 17-19 (the link label ships here in en/sk/pl; SK/PL are drafts for native review). No `resources/manual` files touched.

## Deviations from Plan
1. **[Rule 3] RuleMapper allowlist is wider than the plan's list.** The registry actually uses `bail`, `exists`, `present`, `required_with`, `required_if`, `exclude_unless`, `prohibits`, `prohibited`, `gt`, `size`, `Rule::in`, `Rule::enum` (values read by reflection from the enum cases) and `App\Rules\HasTodoAccess`. Those were added (server-side-only conditions are deliberately ignored in the schema); any other rule still throws (tested with `ends_with:x`).
2. **File responses are `application/octet-stream` binary.** The capability does not declare a MIME (ApiFile carries it at runtime), so the description says the type depends on the stored file. Nested array rules (`items.*.name`) are mapped to nested schemas.
3. Conditional required rules (`required_with` etc.) are not expressed in the schema.

## Verification
- OpenApiTest (10 tests), EndpointMatrixTest, ApiParityTest, ApiAccessPageTest: 441 passed.
- Vitest `tests/js/settings` + `tests/js/i18n-phase17.test.js`: 21 files, 369 tests passed.
- Pint `--test` over the whole repo: PASS (1623 files). `api:openapi --check` exits 0. Docker project fh1718, `down -v` after runs.
- Test also checks: 3.1.0, op count equals registry, every `$ref` resolves, no extra paths, no token/host/mail strings in the file, `--check` fails on a changed file, admin-only download.
- Not verified: the document against an external OpenAPI validator (no tool installed; structural checks are in-house); the Vue link in a browser (no visual check); no full-suite run (17-19).

## Known Stubs
None.

## Threat flags
None new. T-17-67 accepted (admin-only download, no data), T-17-68 mitigated (drift test, unknown rules throw).

## Self-Check: PASSED
