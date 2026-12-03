---
phase: 17-rest-api-tokens-issue-30
plan: 16
subsystem: api
tags: [api, health, privacy, sensitive-throttle, medical-leak-suite]
requires: [17-14, 17-15]
provides:
  - 25 Health records capabilities (7 reads/people + 4 record kinds x create/update/delete/verify + mark given + restore + emergency card), all `sensitive` throttle
  - allowlisted PersonResource, RecordResource, EmergencyCardResource
  - MedicalApiPrivacy: generic API-actor adapter over the MedicalPrivacy scenarios, reused by 17-17 without editing
key-files:
  created:
    - app/Api/Capabilities/Health/* (HealthRecordCapabilities, HealthForm, HealthView, RecordKind, abstract Create/Update/Delete/VerifyRecord + 16 per-kind stubs, person handlers, GetEmergencyCard)
    - app/Api/Resources/Health/{Person,Record,EmergencyCard}Resource.php
    - tests/Support/MedicalApiPrivacy.php
    - tests/Support/EndpointMatrix/api-health-records.php
    - tests/Feature/Api/Modules/{HealthRecordsApiTest,HealthApiLeakTest,HealthApiLogScanTest}.php
  modified:
    - app/Api/CapabilityRegistry.php (list class namespaces)
    - app/Api/Parity/health-records.php (pending now empty)
    - app/Api/Parity/health-documents.php (received health.people.ai.status)
    - tests/Unit/Arch/MedicalPrivacyArchTest.php (two Api Health namespaces in the two medical allowlists)
commits: [f924c3fe, 6092c122, matrix/leak/log-scan commit]
completed: 2026-12-04
---

# Phase 17 Plan 16: Health records capabilities Summary

Health records over the REST API on top of the existing Medical Queries and services with the acting user's Medical Viewer. A person the member may not see (or may not change, for writes), and every record of that person, is a 404 identical to an unknown id; the web answers 403 there. Health tokens need explicit `health:*` scopes (no preset holds Health, so the Parent preset gets 403 `forbidden` until Health is granted in the UI), use the 60/min sensitive throttle and the sensitive kill switch.

## Behaviour
- Reads: people list (id and name, paged; archived people listed separately for members with Edit), one person with visits, allergies, medications, vaccinations and the archive (each group cut to `limit`, `has_more` per group; `section`+`cursor` pages one group), emergency card (audited before it is built, like the web, with the `medical_exported` event).
- Writes: person create/update/delete/restore, visit/allergy/medication/vaccination create/update/delete/verify, mark vaccination given, restore archived record. Delete answers `{outcome: deleted|archived}` (server decides by the delete window) and needs the `delete` scope.
- Input runs through the web FormRequests (`HealthForm`: in-memory request bound to a throwaway route), so required fields, dates, enums and contacts are the web's own rules; an authorize failure becomes 404, validation errors are `field.message_key` only (no values).
- Audit: runner writes `api_call` with `subject` (person) and `record` ids before the handler; never a payload.

## Deviations from Plan
1. **One handler class per capability** (runner resolves a handler without the capability name): abstract `CreateRecord`/`UpdateRecord`/`DeleteRecord`/`VerifyRecord` plus 16 three-line per-kind subclasses, and person handlers; files differ from the plan's PeopleReads/PeopleWrites/RecordWrites/RecordVerify/EmergencyCard grouping.
2. **Capability definitions are built with a loop and two builder closures**, so `grep -c "new Capability("` is 2 and `throttle: 'sensitive'` appears twice (once per builder); the registry contains exactly 25 capabilities, all sensitive (asserted in HealthRecordsApiTest and by RegistryIntegrityTest `throttle_sensitive`). The literal acceptance greps (25/25) are not met by design.
3. **Registry namespace**: `CapabilityRegistry` imported `App\Api\Capabilities\HealthRecord\...` and `HealthDocument\...`, but the plans place both lists under `App\Api\Capabilities\Health`; I changed both imports (17-17 needed the second one too).
4. **Restore record** is `POST health/people/{person}/archive/{record}/restore` with `type` (visit, medication, allergy, vaccination, document) in the body, because route parameters can only be int/uuid.
5. **Mark given** answers the person's vaccination list (`data`), since the web writes a new dose row and clears the old due date and `markGiven` returns only a bool.
6. **PATCH keeps the web's required fields** (e.g. visit needs `visited_on` and `specialty_key`; person needs `name`); unsent optional fields stay. Capability rules are shape checks only; required checks come from the web FormRequests.
7. **health.people.ai.status** was in the health-records pending list; it belongs to 17-17 (its plan covers it), so I moved it to `health-documents.php` pending to make `health-records.php` `'pending' => []`.
8. Provenance is exposed as the web shows it (source and verification only), not who/when.

## Verification
- Task 1 targeted run (HealthRecordsApiTest, ApiParityTest, tests/Unit/Arch, tests/Unit/Api): 101 passed.
- EndpointMatrixTest (all rows including the 25 `api.health_*` rows x 7 roles): 391 passed.
- HealthApiLeakTest (5) and HealthApiLogScanTest (2), HealthRecordsApiTest (13) pass; see final run below.
- Pint over the whole repo: PASS (1585 files). Docker project fh1716, `down -v` after each run.
- Not verified: full test suite (by instruction); Slovak/Polish (no UI text added); a real HTTP client against a deployed server; that the log scan is sensitive to a deliberate leak (relies on the real log channel being active; HealthRecordsApiTest and ApiLogLeakTest already prove the channel writes there).

## User documentation
No web UI change; API documented in 17-19. No `resources/manual` files touched.

## Known Stubs
None.

## Threat flags
None new. T-17-57 (Viewer-scoped Queries, 404 parity across all id capabilities, scoped SELECT/mutation checks), T-17-58 (log scan with marker in logs and audit, 422 does not echo values), T-17-59 (explicit scopes, live level, matrix rows), T-17-60 (api_call row with subject before the handler), T-17-61 (sensitive throttle 61st call 429, kill switch test) mitigated.
