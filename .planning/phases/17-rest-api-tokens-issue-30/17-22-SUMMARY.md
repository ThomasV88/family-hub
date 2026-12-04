---
phase: 17-rest-api-tokens-issue-30
plan: 22
requirements: [API-04, API-05, CAP-02, CAP-04]
---

# Phase 17 Plan 22: Shopping catalog and stores over the API Summary

Seven capabilities (`ShoppingCatalogCapabilities`: list catalog/stores/units, create/update/delete catalog item, create/update/delete store) calling `CatalogService`, `StoreService` and `SettingsPayload` exactly like Settings > Shopping; units writes stay excluded with their own reason.

## Commits
- 304a45c2 capabilities, resources, registry entry, ShoppingCatalogApiTest
- 7dd07f0e parity (7 routes now covered, units keep an explicit admin-only reason), nine-list count, matrix rows

## Decision: catalog read level
The web shows the catalog only to holders who can edit items (ListPayload `editItems`) and the stores to those who can create lists; Settings > Shopping needs Shopping edit. So the definition keeps View (registry rule for read-only) but `ListCatalog` answers 404 `not_found` below Edit through an injected `AccessGate` (as 17-17). Matrix: guestPreset 404 on the list.

## Details
- Resources are allowlists: catalog item id, name, default_unit_id, has_image; store id, name, has_image; unit id, key, name (localized), built_in. Never paths or image versions.
- Writes use PATCH (web uses PUT), bodies replace name and default_unit_id as the web form does. Rules copied as plain data from CatalogItemRequest/StoreRequest (no in-memory FormRequest needed).
- Delete capabilities are destructive (delete grant); the "without delete grant 403" case is in ShoppingCatalogApiTest, not as a second matrix row (a matrix key can only hold one row per capability).
- Matrix data uses closures to give each per-role call a unique name (duplicates are refused).

## Deviations
- [Rule 3] The first ListCatalog used `::query(`, forbidden by ApiArchTest; switched to `SettingsPayload::for()` plus `make()` on the resources.

## Verification (Docker project fh1722, torn down after)
- ShoppingCatalogApiTest, tests/Unit/Api, tests/Unit/Arch, ApiParityTest, web CatalogSettingsTest, SettingsPageTest, UnitSettingsTest: 112 passed.
- EndpointMatrixTest + ApiMatrixTest filtered to the 7 own capabilities: 7 passed (49 assertions).
- Pint `--test` on the whole repo: one failure, `database/seeders/Staging/FinanceSeeder.php` (class_attributes_separation), not my file (another plan's work in flight); my files are clean.
- Not run: full ApiParityTest completeness against other plans' routes beyond the file run above (it passed), full matrix, OpenApiTest (stays red until 17-33 regenerates docs/api/openapi.json, not regenerated).

## User documentation
No web UI change; API manual in 17-33 (no resources/manual file touched).

## Known stubs
None.

## Self-Check: PASSED
