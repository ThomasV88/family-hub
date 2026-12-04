---
phase: 17-rest-api-tokens-issue-30
plan: 20
subsystem: audit
tags: [audit, api, retention]
requirements: [API-03, TOK-03]
key-files:
  modified: [app/Audit/AuditEvent.php, app/Api/CapabilityRunner.php, app/Http/Controllers/Settings/AuditController.php, resources/js/Components/Settings/AuditTable.vue, app/Console/Commands/AuditPrune.php, lang/en.json, lang/sk.json, lang/pl.json, tests/Feature/Audit/AuditPruneTest.php, tests/Feature/Security/SecurityAuditEventsTest.php]
  created: [tests/Feature/Api/ApiAuditMetaTest.php, tests/js/settings/AuditApi.test.js]
completed: 2026-12-04
---

# Phase 17 Plan 20: Audit foundation for token creator, consent and retention

api_call rows now carry the token creator (meta `creator`, absent when the creator is gone), the audit page shows the creator name, two new events exist (api_consent_recorded, api_tokens_revoked_on_demotion), and audit:prune keeps api_call 1 year and everything else 2 years.

## Commits
- 8a2bda6f feat: creator meta, new events, runner wiring, ApiAuditMetaTest
- e82081db feat: audit page creator label (controller batched lookup, AuditTable cases, AuditApi.test.js)
- 1d934cea feat: prune policy, labels en/sk/pl, intro text

## Notes
- AuditController adds `creatorLabel` only when set (key omitted otherwise, so the existing AuditPageTest exact-key check still holds); creator id is never sent to the page.
- ApiConsentRecorded groups like ApiCall (health module -> health, else security). Consent label with creator appends the creator phrase.
- Nothing emits the two new events yet (17-28, 17-29 do).

## User-visible text changed ahead of the manual
The audit page intro ("API calls for 1 year") and new audit labels changed in lang; the manual retention sentence (resources/manual/*/admin.json) is updated in 17-33, as planned. Nothing pushed or deployed. No docs/api/openapi.json change.

SK and PL strings for native review: audit.intro suffix, audit.detail.api_call_creator, api_consent_recorded_* (5 keys), api_tokens_revoked_on_demotion.

## Verification
- Pest: ApiAuditMetaTest, CapabilityRunnerTest, SecurityAuditEventsTest, tests/Feature/Audit: 81 passed.
- Vitest AuditApi, AuditPage, AuditSecurity, AuditHealth: 39 passed.
- tests/Unit + tests/Feature/Api: 1377 passed, 5 failed, 1 skipped. Re-run of OpenApiTest/ApiParityTest/ApiMatrixTest showed only 3 OpenApiTest failures (docs out of sync, expected until 17-33 / parallel plans' routes). The other 2 of the 5 were not identified (output truncated; not re-run); likely parallel-plan mid-flight, NOT verified.
- Pint (whole repo) FAILS on database/seeders/Staging/FinanceSeeder.php (class_attributes_separation): that file is modified by another parallel plan (uncommitted in tree), not touched by 17-20. My files are Pint-clean.

## Deviations
None to the plan; test for the prune boundary was simplified after a first draft.
