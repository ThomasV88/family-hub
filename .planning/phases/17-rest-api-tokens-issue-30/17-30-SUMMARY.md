---
phase: 17-rest-api-tokens-issue-30
plan: 30
subsystem: api
tags: [health, ai, consent, notice, audit]
requires: [17-27, 17-29, 17-34]
provides: ["Health AI notice acknowledgement through a token, audited as consent events"]
key-files:
  created:
    - app/Api/Capabilities/Health/NoticeInput.php
    - tests/Feature/Api/Modules/HealthNoticeApiTest.php
  modified:
    - app/Api/Capabilities/Health/StartAiRun.php
    - app/Api/Capabilities/Health/CreateUploadBatch.php
    - app/Api/Capabilities/Health/RescanBatchItem.php
    - app/Api/Capabilities/Health/HealthDocumentCapabilities.php
    - tests/Feature/Api/Modules/HealthAiApiTest.php
    - tests/Feature/Api/Modules/HealthBatchesApiTest.php
    - tests/Feature/Api/Modules/HealthBatchItemsApiTest.php
metrics:
  tasks: 2
---

# Phase 17 Plan 30: Health notice acknowledgement over the API Summary

`health_start_ai_run`, `health_create_upload_batch` and `health_rescan_batch_item` accept `acknowledged`, `providers` and `text_notice`; the acknowledgement is stored by the web's own query methods and audited with `ConsentAudit` rows `health_ai_notice` (and `health_ocr_notice` when OCR is on and `text_notice` was sent), subject = person, in the same transaction before the action.

## What was built

- `NoticeInput` (injectable service, not a handler): shared rules, value extraction, `run()` and `required()`.
  - `run()` calls the unchanged web query with the three values. Only when the flag is sent AND the member has not acknowledged yet does it wrap the call in `ConsentAudit::within` (once per kind, nested). The wrapped closure reports "stored" iff `AiRunQuery::noticeAcknowledged` is true after the query, so refusals (stale providers, missing text statement, consent_off, busy, existing open batch, unknown rescan item) roll the consent row back; a queued run / created batch / queued rescan keeps it. An already acknowledged member writes no row (nothing is acknowledged).
  - `required()` builds the 409 with 17-29's `ApiDenied` details: `providers` (enabled provider keys) and `text_notice` (bool, `config('ai.ocr.enabled')`) only.
- A stale provider set gives the web's outcome, 409 `notice_required` with the current providers (no separate `notice_changed` code exists in the Health queries).
- The per-person AI consent is untouched: `consent_off` is checked by the query before the notice, nothing switches it on (tested).
- Descriptions start with "SENSITIVE consent action:" and mention the prompt-injection risk (kept at 300 characters or fewer, enforced by the registry integrity test).

## Prompt-injection risk accepted by the owner

Acknowledging this notice through a token lets the member's medical documents leave the server for an AI provider (OpenAI Codex / GitHub Copilot). An agent that processes untrusted content (an uploaded document, a web page, a message) could be steered by an injected instruction into acknowledging the notice and starting runs. The owner accepted this residual risk (decision 2026-12-04). Mitigations: it needs `health:write` + `health:documents`, the person's AI consent must still be on (never switched by this), every acknowledgement leaves consent audit rows, the `sensitive_off` kill switch refuses it, the `ai` throttle applies, a failing audit write stores nothing. The API manual warning is 17-33.

## Tests

- New `HealthNoticeApiTest`: 28 tests (9 behaviours x 3 capabilities + description test): 409 with details, acknowledged success with both consent rows and ack stored as the web stores it, stale providers, missing text statement, OCR off (only the provider row), consent_off not switched, `FailingAuditLogger` stores nothing, kill switch, already-acknowledged writes no row; rows contain no provider names or document titles. Passed.
- The three old "token never acknowledges" assertions are reworded to "without the flag 409".
- Full run `tests/Feature/Api tests/Feature/Health tests/Unit/Api tests/Unit/Arch tests/Feature/Manual`: Pint clean; 1091 passed, 5 failed. After regenerating `docs/api/openapi.json` (committed with the tests; it was out of sync with the registry) the OpenApi tests pass except `it is not an API route and is excluded...` (expects 'web-only' in the exclusion reason changed by plan 17-32, not this plan). `RecipePhotosApiTest` failed once with a 401 and passed on rerun (flaky, unrelated).

## Deviations from Plan

None in behaviour. Notes: the "stale providers" outcome is `notice_required` (the web's outcome) rather than `notice_changed`. No web UI change; no manual files touched (API manual is 17-33).

## Not verified

No real AI CLI was run (job bus faked). Pint was run over the repo in Docker before the final test run.
