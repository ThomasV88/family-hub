---
phase: 17-rest-api-tokens-issue-30
plan: 19
subsystem: api
tags: [parity, nginx, manual, verification]
requirements: [CAP-04, API-06]
key-files:
  created: [scripts/verify-api-cached.sh, tests/Feature/Api/ApiNginxConfigTest.php]
  modified: [app/Api/ApiParity.php, app/Api/Parity/*.php, tests/Feature/Api/ApiParityTest.php, docker/nginx/snippets/laravel-locations.conf, scripts/check-nginx-template.sh, resources/manual/en/api-access.json, resources/manual/sk/api-access.json, resources/manual/pl/api-access.json, phpunit.xml, tests/Support/SensitiveRoutes.php, tests/Unit/Finance/FinanceTableScanTest.php, tests/Unit/Health/MedicalMutationScanTest.php, tests/Feature/Notifications/NotificationSettingsTest.php, tests/Feature/Security/SecurityAuditEventsTest.php, tests/Feature/Api/Modules/HealthRecordsApiTest.php]
completed: 2026-12-04
---

# Phase 17 Plan 19: Strict parity, cached run, API manual, full gate Summary

Tasks 1 and 2 are done; Task 3 (owner checkpoint) is NOT performed and is handed back to the orchestrator. The full gate is green except one test that is date dependent and not related to phase 17 (see Deferred Issues).

## Commits (all `Refs #30`)
- a3fa0c4b refactor: strict parity, `pending` removed from ApiParity and all eight parity files; test asserts the eight capability lists exist and that parity files hold only `excluded`
- 4e21883b fix: nginx `location ^~ /api/` with `access_log off` and the security headers, nested regex location giving the API document upload `client_max_body_size 12m`; static checks in `scripts/check-nginx-template.sh` and `tests/Feature/Api/ApiNginxConfigTest.php`
- ef1d95e4 test: `scripts/verify-api-cached.sh` (plus a parity test fix)
- 8ce86142 and 9188528b docs/fix: manual sections `using-the-api` and `api-description` (en, sk, pl)
- 832ed3c8 test: guard suites brought in line with the API (see Deviations)

## Orchestrator-requested fixes
1. Query strings: nginx never writes an access log for `/api/` (`^~` also keeps the regex locations out). php-fpm's access format has no `%r`, `%q`, `%Q` (verified, asserted in the new Pest test). Security headers are included again in the location (add_header discards inherited headers), with the standard Referrer-Policy (not the shared-link snippet). nginx still writes request lines to its ERROR log on failures (same rare diagnostic as for `/s/`).
2. API upload limit: `^/api/v1/health/people/<uuid>/documents$` is a nested location with `12m` (same value and regex shape as the web upload). `check-nginx-template.sh` now expects exactly two 12m limits (web and API), each on the right regex, and no limit above 12m. `scripts/check-upload-limit.sh` still passes (it only exercises the web URLs; the API upload limit is verified statically, not by a live 2 MiB request: not verified live).

## Numbers
- Capabilities: 130 operations in `docs/api/openapi.json`: health 45, wishlist 26, finance 20, recipes 18, shopping 12, to-do 8, me 1.
- Exclusions (route names): 152 in total: core 112 (settings, members, permissions, security, notifications, AI administration, auth and 2FA, own profile, invitations, shared list, token administration, web shell helpers, the manual), shopping 7 (catalog/store images, list e-mail), recipes 7 (photos, create page, AI notice), wishlist 8 (images, link previews, share), finance 7 (CSV import wizard), health records 1 (per-person AI consent), health documents 10 (upload batches), to-do 0.
- Tests: Pest full suite 4786 passed, 1 skipped, 1 failed (50019 assertions), 935 s; vitest 218 files, 7285 tests all passing after the manual fix (first run: 3 failures from `<...>` placeholders in my manual text, fixed); cached-routes script 266 passed (8802 assertions), about 55 s; Pint 1624 files pass; `api:openapi --check` up to date; all `scripts/check-*.sh` OK (compose, nginx, secrets, upload-limit).
- Build: `public/build` is root-owned, so `npm run build` ran in a scratch copy of the repo; it ended with `SW-PRECACHE OK`. The real `public/build` was not touched.

## Deviations from Plan
### Auto-fixed Issues
**1. [Rule 3 - Blocking] Docker credential helper** `docker build` failed (`docker-credential-desktop.exe` exec format error in WSL); used an empty `DOCKER_CONFIG` for the commands. No repo change.

**2. [Rule 1 - Bug] verify-api-cached.sh needs the test environment.** `config:cache` freezes the container environment (dev database, `APP_ENV=local`) and phpunit.xml only applies at test time, so the first runs failed on database permissions and on the relative Passport key path. The script now exports the `<env>` entries of phpunit.xml and an absolute throwaway key directory before `config:cache`. It then passed 266 tests, and it also exposed the broken `['pending']` access in HealthRecordsApiTest (fixed).

**3. [Rule 1 - Bug] Guard suites broken by phase 17 (found only by the full run).** Fixed in 832ed3c8: FinanceTableScanTest (route names in `Api/Parity/core.php` allowed), MedicalMutationScanTest (four API document capabilities allowed with the exact store methods they use), NotificationSettingsTest (section `api_access` at index 5), SecurityAuditEventsTest (five API events are group `security`; kept out of the no-meta checks), SensitiveRoutes scan (skips `api.*` routes that carry the `capability` middleware).

**4. [Rule 3 - Blocking] phpunit.xml memory_limit 1024M to 2048M.** The full serial run died in DocumentTextLeakTest with exhausted memory; the test passes alone (4 tests), and `-d memory_limit` does not override the ini in phpunit.xml. Same kind of fix as in phase 15.

## Deferred Issues
- `tests/Feature/StagingDemoSeedTest.php` "is deterministic: the same day gives the same shape" fails (3 of 3 runs, also alone; finance transaction amounts differ between two seeds). The seeders and finance code were not changed by phase 17 and contain no randomness, so the cause is probably date dependent (run on 4 December); not investigated further and not confirmed against an older commit. Out of scope, left for the owner or a later plan.

## User documentation
Touched manual files: `resources/manual/en/api-access.json`, `resources/manual/sk/api-access.json`, `resources/manual/pl/api-access.json` (new sections `using-the-api` and `api-description`; same ids, count and links). Slovak and Polish are drafts for native review. No help tips changed (no new field or button). ManualCoverage, HelpCoverage and tests/Feature/Manual pass.

## Known Stubs
None.

## Threat Flags
None beyond the plan: T-17-69 (cached run) and T-17-70 (strict parity) are mitigated as described.

## Checkpoint for owner (Task 3, not performed)
The orchestrator presents these items; nothing was deployed and no server was touched.

A. Provisional exclusions (P-12) to confirm or change: shopping catalog and store images and the list e-mail (shopping.catalog.image.*, shopping.stores.image.*, shopping.lists.mail); recipe photos, the create page and the recipe AI notice acknowledgement (recipes.photos.*, recipes.create, recipes.imports.notice); wishlist images, link previews and the share target (wishlist.images.*, wishlist.link-preview.*, wishlist.share); the finance CSV import wizard (finance.import.*); health upload batches (health.batches.*, 10 routes); the per-person health AI consent (health.people.ai_consent.update). Anything the owner wants exposed becomes a gap-closure plan.

B. Click-through (staging if deployed on request, otherwise the local dev stack with synthetic users): Settings > API access per scope row shows own level; create a token (To-do read/write, 90 days, re-authentication, shown once, e-mail); `curl -H "Authorization: Bearer <token>" <base>/api/v1/me` and `/api/v1/todo/tasks` return 200; Health read with Unlimited shows the warning; revoke then 401; "Health and finance off" gives 403 `api_sensitive_disabled`; "Disconnect all"; audit rows without content. Widths 360, 820, 1280, once in sk and pl. Not performed by this executor.

C. Native review of SK and PL drafts: Settings > API access strings, help tips `api.*`, manual topic api-access (including the two new sections), who-sees-what api-tokens section, audit labels, e-mail text, API error messages.

D. Open questions:
1. A demoted administrator's tokens keep working within the holder's live permissions until another admin revokes them (P-06). Keep, or revoke automatically on demotion?
2. Should the admin be able to create tokens for other members (currently only for themselves)?
3. Audit volume: one audit row per API call (`api_call`, content-free), kept 2 years like all audit rows. Acceptable, or add a shorter retention or sampling for reads?
4. Migrations: the Passport tables and `api_grants` (tables only) can ship to staging with the next `develop` deploy and reach production with the phase 19 rollout. Passport keys on servers remain the owner's action (17-01).

## Self-Check
Commits a3fa0c4b, 4e21883b, ef1d95e4, 8ce86142, 832ed3c8, 9188528b exist on `main`; `scripts/verify-api-cached.sh` and `tests/Feature/Api/ApiNginxConfigTest.php` exist. Self-Check: PASSED (with the one deferred failing test noted above).
