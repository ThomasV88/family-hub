---
phase: 18-mcp-server-oauth-issue-30
plan: 02
subsystem: oauth-schema
tags: [oauth, migrations, audit, api_access]
requirements: [OAUTH-01, OAUTH-05]
key-files:
  created:
    - database/migrations/2026_12_05_000001_add_oauth_columns_to_api_grants_table.php
    - database/migrations/2026_12_05_000002_create_oauth_client_profiles_table.php
    - database/migrations/2026_12_05_000003_add_api_access_to_users_table.php
    - database/migrations/2026_12_05_000004_add_rotated_at_to_oauth_refresh_tokens_table.php
    - app/Models/OauthClientProfile.php
    - app/Api/Parity/{oauth,oauth-authorize,mcp-transport,connected-apps}.php
    - tests/Feature/Oauth/OauthSchemaTest.php
  modified: [app/Models/ApiGrant.php, app/Models/User.php, app/Audit/AuditEvent.php, app/Api/ApiParity.php, lang/en.json, lang/sk.json, lang/pl.json]
commits: [3dea57a1, 87158fa6]
---

# Phase 18 Plan 02: OAuth schema foundations Summary

OAuth grants in the `api_grants` ledger (nullable `token_id`, `client_id`, check constraint, partial unique index), the `oauth_client_profiles` registry, `users.api_access` with `User::mayUseApi()`, `oauth_refresh_tokens.rotated_at`, six audit events with en/sk/pl labels and four empty parity areas.

## Decisions implemented
P18-07 to P18-11b exactly as planned. Details: `client_id` on `api_grants` has no foreign key (survives client deletion in the ledger; plan did not specify one) and is indexed. Down migration of 000001 deletes oauth rows so not-null/unique can be restored.

## Deviations
- Parity area files contain only `'excluded' => []` (no `'covered'` key): the existing ApiParityTest asserts every Parity file has exactly the key `excluded`. Later plans must add only `excluded`.
- Audit logger throws (not silently drops) on a key outside the allowlist; tests assert the throw.
- Audit labels live under `audit.detail.*` in lang JSON.

## Verification
- OauthSchemaTest (9 tests), tests/Feature/Api/Tokens, PassportSpikeTest, tests/Feature/Audit, ApiAuditMetaTest, ApiParityTest: all passed (last scoped runs green; first Task 1 run had 65 passed after fixes to the test file itself).
- Pint whole repo: pass (1730 files).
- tests/js/i18n.test.js: 20 passed.
- Rollback: migrate:fresh on the test DB (as fh_owner), rollback of the four migrations (--step=6 because two later-named migrations sit above) and re-migrate ran cleanly.
- Not run: full Pest suite (other plans were mid-flight).
- Docker: used an empty DOCKER_CONFIG dir; scripts/docker-test.sh from 18-01 was present.

## User documentation
No user-visible change beyond new audit log labels (Settings > Audit); no manual or help edits. SK/PL labels are drafts for native review: `member_api_access_changed`, `oauth_client_registered`, `oauth_connected`, `oauth_disconnected`, `oauth_grants_revoked`, `oauth_refresh_reuse`.

## Known Stubs
None.

## Self-Check: PASSED
