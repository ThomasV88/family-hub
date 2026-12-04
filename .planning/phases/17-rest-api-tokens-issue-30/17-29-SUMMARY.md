# Phase 17 Plan 29: Consent capabilities Summary

Structured plain-data `details` on API refusals, a `ConsentAudit` helper (audit row in the same transaction, before the change) and two SENSITIVE consent capabilities: `recipes_acknowledge_import_notice` and `health_set_ai_consent`.

## Commits
- df8552af feat(17-29): structured plain-data details on API refusals
- (task 2) feat(17-29): consent and notice acknowledgements as audited sensitive capabilities
- (task 3) test(17-29): parity, matrix rows and counts for the consent capabilities

## What was built
- `ApiDenied` 4th constructor arg `details` (plain-data guard: string keys, scalars/null or one-level lists/maps; else InvalidArgumentException); rendered only when non-empty. OpenAPI error schema has optional `details`. `bootstrap/app.php` untouched (renderer already passes the ApiDenied through).
- `App\Api\ConsentAudit::within()` (+ internal `ConsentNotStored`): transaction, `AuditLogger::record(ApiConsentRecorded, holder, meta, null, Module)` first (Module is the 5th argument, not meta), then the action; an action result of `false` rolls the audit row back and returns false; any exception (including a failing audit write) propagates, nothing stored (fail closed).
- `recipes_acknowledge_import_notice` (POST recipes/imports/notice, 204): stale set -> 409 `notice_changed` with `details.providers`. `recipes_start_import` notice_required now carries `details.providers`.
- `health_set_ai_consent` (PATCH health/people/{person}/ai-consent, sensitive throttle): HealthView lookup at Edit (hidden/unknown/view-only person 404), then `SubjectQuery::setConsent`; answers `{person, ai_consent}`.
- Parity: recipes excludes only `recipes.create`; health-records has no exclusions. Matrix file `tests/Support/EndpointMatrix/api-consent.php`. HealthRecordsApiTest counts 55->56 and 25->26. RecipesApiTest assertion renamed and checks `details.providers`.

## Prompt-injection risk (for the owner)
Any token holding `recipes:write` can acknowledge the recipe AI notice, and any token holding `health:write` can switch a person's AI consent on or off, on behalf of its holder. An AI agent that reads untrusted content (a recipe page, a document) could be tricked into calling these. Accepted by the owner decision of 2026-12-04. Mitigations: dedicated `api_consent_recorded` audit row per acknowledgement (holder, token, creator, kind, person, value) written before the change in the same transaction; capability descriptions start with "SENSITIVE consent action:" and name the risk; the manual warning is 17-33.

## Deviations
- [Rule 1] Capability descriptions shortened to the 300-character registry limit (RegistryIntegrityTest); the full wording of the plan did not fit. They keep "SENSITIVE consent action", consent-event audit and prompt-injection.
- `MedicalMutationScanTest` needed no allowlist change: SetAiConsent only calls `SubjectQuery::setConsent`, the scan stays green unchanged (file not modified).
- The `providers.*` validation is shape-only (string max 20, array max 5); no check against configured provider keys, because the stricter "set must equal the enabled set" rule already yields 409 for any unknown provider.
- `setConsent` records nothing when the value is unchanged, so MedicalConsentChanged is absent then; the API consent row is still written (the attempt is audited).
- Manual: no user-visible web change; the API manual is 17-33. No `resources/manual/` files touched.

## Verification
- Task 1: tests/Unit/Api, CapabilityRunnerTest, ApiAccessTest, SessionlessTest (81 passed), OpenApiTest --filter=details (1 passed).
- Combined: ConsentApiTest, RecipesApiTest, HealthRecordsApiTest, ApiParityTest, Recipes ImportHttpTest, tests/Feature/Health, tests/Unit/Api, tests/Unit/Health: 759 passed.
- ApiMatrixTest (full) 4 passed; EndpointMatrixTest + ApiMatrixTest filtered on the two new names: 2 passed.
- Pint --test whole repo: pass.
- HealthApiLeakTest run 3 times in a row: 5 passed each time (stable; the earlier intermittent failure did not reproduce, cause not identified).
- Not run: OpenApiTest "in sync" (red until 17-33 regenerates docs/api/openapi.json), full-suite run, ApiArchTest was run earlier together with Task 2 (passed).

## Self-Check: PASSED
