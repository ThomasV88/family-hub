---
phase: 17-rest-api-tokens-issue-30
plan: 05
subsystem: api
tags: [tokens, passport, audit, notification]
requires: [17-01]
provides: [api_grants, Lifetime, ApiTokenService, ApiActor, ApiTokenCreatedNotification]
requirements: [TOK-01, TOK-03, TOK-04, TOK-06, API-03]
metrics:
  commits: [d6aa95a, 01755ca]
---

# Phase 17 Plan 05: Token core Summary

`api_grants` ledger plus `ApiTokenService` as the single admin-only place that mints, lists and revokes personal API tokens, with content-free audit events, an e-mail notice to the creating admin and the `ApiActor` test helper.

## Commits

- d6aa95a api_grants, Lifetime, IssuedToken, ApiTokenService, ApiActor, audit event cases, tests
- 01755ca notification, audit labels (en/sk/pl), mail strings, staging audit rules, notice tests

## Planner decisions implemented

P-06 token belongs to the creating admin, list/revoke are family-wide for any admin; P-02 `expires_at` null = unlimited, JWT exp 20 years; P-15 no 2FA requirement; delete scope only with a `:write` scope; audit meta ids/counts only, group `security`.

## Notes

- Unknown scope: Passport throws `OAuthServerException` (spike finding); mapped to a ValidationException. A stored != requested check remains as a guard (RuntimeException, row removed).
- Validation messages are translation keys (`api.tokens.error.*`, new top-level `api` block in lang/*.json), following the existing GroupService convention.
- The `api_tokens_revoked_all` label has no count (count is in meta); no AuditTable.vue change was made.
- Arch rule for `issue(` is scoped to files that reference `ApiTokenService` (an unrelated `->issue(` exists in app/Medical/Ai/ExtractionValidator.php).
- AuditEvent.php edit (event cases) went in commit 1 with the service, since the service needs them.

## Tests

`tests/Feature/Api`, `tests/Unit/Arch`, `tests/Feature/Audit`, `StagingSeedTest`, `StagingAuditMedicalTest`: 187 passed (includes 17-04 files present in the tree at that time). Pint PASS (1378 files). Docker project fh1705 removed with `down -v`.

## Deviations

None of substance. Not verified: rendering of the mail in a real mail client; the SK/PL strings are drafts needing native review (mail.php `api_token_created_*`, audit labels `api_token_created`/`api_token_revoked`/`api_tokens_revoked_all`, `api.tokens.error.*`).

User documentation: no user-visible change yet (unreachable until the Settings page in 17-08; help tips 17-08, manual 17-10). No `resources/manual/` file touched.

## Known Stubs

None.

## Self-Check: PASSED
