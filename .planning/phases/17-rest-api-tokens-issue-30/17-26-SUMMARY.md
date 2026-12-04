---
phase: 17-rest-api-tokens-issue-30
plan: 26
subsystem: api
tags: [finance, csv-import, multipart, sensitive, capabilities]
requires: [17-15]
provides:
  - "ImportFlow service shared by the web import wizard and the REST API"
  - "finance_get_import_options, finance_preview_import, finance_stage_import, finance_get_import, finance_commit_import, finance_undo_import, finance_discard_import"
affects: [17-32, 17-33]
key-files:
  created:
    - app/Finance/Import/ImportFlow.php
    - app/Api/Capabilities/Finance/Import/*.php (ImportHandler base + 7 handlers)
    - app/Api/Resources/Finance/ImportBatchResource.php
    - tests/Support/EndpointMatrix/api-finance-import.php
    - tests/Feature/Api/Modules/FinanceImportApiTest.php
  modified:
    - app/Http/Controllers/Finance/ImportController.php
    - app/Api/Capabilities/Finance/FinanceCapabilities.php
    - app/Api/Capabilities/Finance/FinanceForm.php
    - app/Api/Parity/finance.php
    - tests/Support/FinancePrivacy.php
    - tests/Feature/Api/Modules/FinanceApiLeakTest.php
    - tests/Unit/Arch/FinancePrivacyArchTest.php
    - tests/Unit/Api/RegistryIntegrityTest.php
requirements: [API-04, API-02, CAP-02, CAP-03, CAP-04]
---

# Phase 17 Plan 26: Finance CSV import over the API Summary

The bank CSV import wizard is now seven capabilities over one `ImportFlow` that the web controller also uses; the web behaviour is unchanged (205 finance web tests green before and after).

## Commits
- 517e216b refactor(17-26): extract ImportFlow from the finance import controller
- 711f4a5e feat(17-26): finance CSV import capabilities over the shared ImportFlow

## For 17-32 (nginx body limit)
Multipart upload URIs: `POST /api/v1/finance/import` (stage) and `POST /api/v1/finance/import/preview`. The web cap is 2 MB per file (`max:2048`, csv/txt).

## What was built
- `ImportFlow`: options, preview, stage, batch, commit, undo, discard; the controller only parses requests and renders.
- Capabilities (all module Finance, scope `finance:write`, level Edit, sensitive throttle): GET `finance/import`, POST `finance/import/preview`, POST `finance/import` (201 `{batch_id}`), GET `finance/import/{batch}`, POST `.../{batch}/commit`, POST `.../{batch}/undo` (delete grant), DELETE `.../{batch}` (204, delete grant).
- Input validated by the web `ImportPreviewRequest`/`ImportUploadRequest`/`ImportCommitRequest` through `FinanceForm`; an account not visible to the holder is 404 (checked before validation), hidden/foreign/unknown batch is one identical 404; committed batch committed again is 409.
- Web per-user limits enforced in handlers (preview 30, stage 10, commit/undo/discard 20 per minute, RateLimiter keys `api-finance-import-<step>:<user>`), Retry-After on 429.
- `ImportBatchResource` allowlist: no row hash, no raw line, no account number. Audit rows hold `record` (batch id) only.
- Parity `finance.php` excluded list is empty. Matrix file with 7 rows x 7 roles. `{batch}` variant added to `FinancePrivacy::apiSurfaces`; FinanceApiLeakTest now covers get/commit/undo/discard of import batches (hidden = random id 404, scoped mutations, no canary).

## Verification
- tests/Feature/Finance (web, after refactor): 205 passed.
- FinanceImportApiTest (9), FinanceApiLeakTest, FinanceApiTest, ApiParityTest, tests/Unit/Arch, tests/Unit/Api, tests/Unit/Finance: 267 passed.
- Matrix rows of this plan (EndpointMatrixTest + ApiMatrixTest, filter on the 7 capability names): 7 passed.
- Pint whole repo: PASS. Docker project `fh1726`, `down -v` after each run.
- Not run: full test suite, OpenApiTest "in sync" (docs/api/openapi.json not regenerated, left for 17-33), full EndpointMatrix completeness (other plans in flight). ApiParityTest was green at my last run.

## Deviations from Plan
1. [Rule 3 - Blocking] `RegistryIntegrityTest` allowed `destructive` only on DELETE; undo is a POST by design. Relaxed the rule to DELETE or POST (GET/readOnly still rejected). Other plans adding destructive POST capabilities benefit too.
2. [Rule 3 - Blocking] `FinanceForm::resolve` now moves `UploadedFile` values from the input into the request's file bag (files are not parameters), additive.
3. [Rule 1] Capability descriptions are capped at 300 characters by the registry integrity test; the stage and get descriptions were shortened (settings keys are described in 17-33 docs).
4. Options `accounts` carry the web page's three fields (id, name, currency), not the five-field `AccountResource` (no balance/type are needed to choose an account); still masked.
5. `FinanceApiLeakTest` writes set excludes preview and stage (multipart; their hidden-account 404 and no-leak checks are in FinanceImportApiTest); counts updated 20 to 27 capabilities, 9 to 12 hidden-id writes, 15 to 18 scoped-mutation writes. `captureApi` token now carries finance:write too (the import reads need it).
6. Preview/stage refusals use `file.<code>` keys (`file.binary`, `file.too_large`, `file.too_many_rows`, `file.empty`, `file.decode_failed`) for ImportError, and the web message keys (`settings.imp.err_profile`, `file.imp.err_type`) for FormRequest failures.

## Notes for the owner
- No user-visible web change, so no manual/help update here; the API manual is 17-33.
- Prompt-injection note: an agent with finance:write can stage and commit imports (not just read); undo and discard still need the explicit delete grant.

## Known Stubs
None.

## Self-Check: PASSED
Created files exist; commits 517e216b and 711f4a5e exist.
