---
phase: 17
slug: rest-api-tokens-issue-30
status: draft
nyquist_compliant: true
wave_0_complete: false
created: 2026-12-03
---

# Phase 17 — Validation Strategy

> Per-phase validation contract for feedback sampling during execution. Source: `17-RESEARCH.md` section "Validation Architecture", mapped onto plans 17-01 to 17-19.

---

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest 4.7 on PHPUnit 12.5 (Postgres `family_hub_test` as `fh_owner`), Vitest for JS |
| **Config file** | `phpunit.xml`, `tests/Pest.php`, `tests/bootstrap.php` (17-01 adds throwaway Passport keys via `tests/Support/PassportKeys.php`), `vitest.config.*` |
| **Quick run command** | `docker compose -p fh17NN run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Unit/Api tests/Unit/Arch/ApiArchTest.php --compact; docker compose -p fh17NN down -v` (NN = plan number) |
| **Full suite command** | `docker compose -p fh1719 run --rm app php -d memory_limit=1G ./vendor/bin/pest --compact` + `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run --testTimeout=30000 && npm run build"` + `bash scripts/verify-api-cached.sh` (route:cache + config:cache run) + Pint, then `docker compose -p fh1719 down -v` |
| **Estimated runtime** | quick ~60-120 s per task; full ~15-25 min (runs only in 17-19) |

---

## Sampling Rate

- **After every task commit:** the task's `<automated>` command (targeted Pest/Vitest files of that task plus the module's existing suite for refactors and extractions).
- **After every plan wave:** `tests/Feature/Api`, `tests/Unit/Api`, `tests/Unit/Arch`, `tests/Feature/Access/EndpointMatrixTest.php` and the leak suites of the modules touched in that wave (Wishlist, Finance, Health).
- **Before `/gsd-verify-work`:** 17-19 Task 2 full gate must be green (full Pest, all Vitest, build, cached-routes run, Pint, check scripts, `api:openapi --check`).
- **Max feedback latency:** about 120 seconds per task command.

---

## Per-Task Verification Map

| Task ID | Plan | Wave | Requirement | Threat Ref | Secure Behavior / Task | Test Type | Automated Command | File Exists | Status |
|---------|------|------|-------------|------------|------------------------|-----------|-------------------|-------------|--------|
| 17-01-01 | 01 | 1 | TOK-01, TOK-06 | T-17-01, T-17-02 | Install Passport by hand, scope vocabulary and config (P-01, P-02, P-10, P-13) | arch/feature | `docker compose -p fh1701 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Unit/Api/ApiScopesTest.php tests/Feature/Access/EndpointMatrixTest.php --compact && docker compose -p fh1701 run --rm app ./vendor/bin/pint --test; docker compose -p fh1701 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-01-02 | 01 | 1 | TOK-01, TOK-06 | T-17-01, T-17-02 | Keys, client provisioner, deploy hook and the spike test proving lifetime, scopes, revocat | arch/feature | `docker compose -p fh1701 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/PassportSpikeTest.php tests/Unit/Api/ApiScopesTest.php tests/Feature/HomePageTest.php --compact && docker compose -p fh1701 run --rm app ./vendor/bin/pint --test && test "$(git ls-files \| grep -Ec '\.(key\|pem)$')" = 0; docker compose -p fh1701 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-01-03 | 01 | 1 | TOK-01, TOK-06 | T-17-01, T-17-02 | Owner confirms the key storage approach and the spike results | checkpoint | `test -f .planning/phases/17-rest-api-tokens-issue-30/17-01-SUMMARY.md && grep -q "Spike notes" .planning/phases/17-rest-api-tokens-issue-30/17-01-SUMMARY.md` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-02-01 | 02 | 1 | CAP-02 | T-17-06, T-17-07 | TaskQuery and TaskActions, controllers rewired (CAP-02) | arch/feature | `docker compose -p fh1702 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Todo tests/Feature/Access/EndpointMatrixTest.php --compact` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-02-02 | 02 | 1 | CAP-02 | T-17-06, T-17-07 | Recipes import prefill lookup into a query class (CAP-02) | arch/feature | `docker compose -p fh1702 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Recipes --compact && docker compose -p fh1702 run --rm app ./vendor/bin/pint --test; docker compose -p fh1702 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-03-01 | 03 | 1 | CAP-02 | T-17-09, T-17-10 | Query classes and Request-free props (CAP-02) | arch/feature | `docker compose -p fh1703 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Wishlist/WishQueryTest.php tests/Unit/Arch/WishlistPrivacyArchTest.php tests/Feature/Wishlist/ListPageTest.php --compact` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-03-02 | 03 | 1 | CAP-02 | T-17-09, T-17-10 | Rewire the ten Wishlist controllers, privacy suites green (CAP-02, pitfall 10) | arch/feature | `docker compose -p fh1703 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Wishlist tests/Unit/Arch tests/Feature/Access/EndpointMatrixTest.php --compact && docker compose -p fh1703 run --rm app ./vendor/bin/pint --test; docker compose -p fh1703 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-04-01 | 04 | 2 | CAP-01, CAP-02, CAP-04 | T-17-12, T-17-13 | Contracts, registry, empty module lists, integrity and arch tests (CAP-01, CAP-02) | arch/feature | `docker compose -p fh1704 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Unit/Api tests/Unit/Arch/ApiArchTest.php --compact` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-04-02 | 04 | 2 | CAP-01, CAP-02, CAP-04 | T-17-12, T-17-13 | ApiParity with the full initial exclusion list, red first then pending (CAP-04, P-12) | arch/feature | `docker compose -p fh1704 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/ApiParityTest.php tests/Unit/Api tests/Unit/Arch/ApiArchTest.php tests/Feature/Access/EndpointMatrixTest.php --compact && docker compose -p fh1704 run --rm app ./vendor/bin/pint --test; docker compose -p fh1704 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-05-01 | 05 | 2 | TOK-01, TOK-03, TOK-04, TOK-06, API-03 | T-17-16, T-17-17 | api_grants, Lifetime and ApiTokenService with admin-only rule (TOK-01, TOK-03, TOK-04, TOK | arch/feature | `docker compose -p fh1705 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Tokens/ApiTokenServiceTest.php tests/Unit/Arch/ApiTokenArchTest.php tests/Feature/Api/PassportSpikeTest.php --compact; docker compose -p fh1705 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-05-02 | 05 | 2 | TOK-01, TOK-03, TOK-04, TOK-06, API-03 | T-17-16, T-17-17 | Audit events, e-mail notice and staging audit rule (TOK-04, API-03) | arch/feature | `docker compose -p fh1705 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Tokens tests/Feature/Audit tests/Unit/Arch/ApiTokenArchTest.php tests/Feature/StagingSeedTest.php --compact && docker compose -p fh1705 run --rm app ./vendor/bin/pint --test; docker compose -p fh1705 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-06-01 | 06 | 3 | CAP-03, API-03, API-05, TOK-05 | T-17-22, T-17-23 | Audit events, error envelope, audit ids and the kill switch service (API-03, TOK-05) | arch/feature | `docker compose -p fh1706 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/ApiAccessTest.php tests/Feature/Audit --compact; docker compose -p fh1706 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-06-02 | 06 | 3 | CAP-03, API-03, API-05, TOK-05 | T-17-22, T-17-23 | ApiContext and the CapabilityRunner (CAP-03, API-03, API-05) | arch/feature | `docker compose -p fh1706 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Unit/Arch/ApiArchTest.php --compact && docker compose -p fh1706 run --rm app ./vendor/bin/pint --test; docker compose -p fh1706 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-07-01 | 07 | 4 | API-01, API-02, CAP-01, CAP-03, TOK-03, TOK-05 | T-17-28, T-17-29 | Sessionless api group, Bearer-only gate, routes from the registry, limiters, api_whoami (A | arch/feature | `docker compose -p fh1707 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/SessionlessTest.php tests/Feature/CacheHeadersTest.php tests/Unit/Api tests/Unit/Arch/ApiArchTest.php --compact; docker compose -p fh1707 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-07-02 | 07 | 4 | API-01, API-02, CAP-01, CAP-03, TOK-03, TOK-05 | T-17-28, T-17-29 | Lifecycle checks, failed-auth throttle, locale, Bearer matrix rows, throttle and log-leak  | arch/feature | `docker compose -p fh1707 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access/EndpointMatrixTest.php --compact && docker compose -p fh1707 run --rm app ./vendor/bin/pint --test; docker compose -p fh1707 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-08-01 | 08 | 4 | TOK-01, TOK-02, TOK-03, TOK-04, TOK-05, TOK-06 | T-17-35, T-17-36 | Controller, routes, placeholder page, parity exclusions, matrix rows, purge schedule (TOK- | arch/feature | `docker compose -p fh1708 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Settings/ApiAccessPageTest.php tests/Feature/Access/EndpointMatrixTest.php tests/Feature/Api/ApiParityTest.php --compact; docker compose -p fh1708 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-08-02 | 08 | 4 | TOK-01, TOK-02, TOK-03, TOK-04, TOK-05, TOK-06 | T-17-35, T-17-36 | Vue page and strings (TOK-01, TOK-02, TOK-03, TOK-05, TOK-06) | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/settings/ApiAccess.test.js tests/js/i18n-phase17.test.js --testTimeout=30000 && npm run build"` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-08-03 | 08 | 4 | TOK-01, TOK-02, TOK-03, TOK-04, TOK-05, TOK-06 | T-17-35, T-17-36 | Green help tips in en/sk/pl (documentation rule) | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/help tests/js/settings/ApiAccess.test.js --testTimeout=30000 && npm run build" && docker compose -p fh1708 run --rm app ./vendor/bin/pint --test; docker compose -p fh1708 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-09-01 | 09 | 5 | CAP-03, API-01, CAP-02 | T-17-71, T-17-72 | Pagination and todo_list_tasks end to end (CAP-02, CAP-03) | arch/feature | `docker compose -p fh1709 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Modules/TodoListApiTest.php tests/Feature/Api/ApiParityTest.php tests/Feature/Access/EndpointMatrixTest.php tests/Unit/Api tests/Unit/Arch/ApiArchTest.php --compact; docker compose -p fh1709 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-09-02 | 09 | 5 | CAP-03, API-01, CAP-02 | T-17-71, T-17-72 | Generic API matrix and nginx log check (CAP-03, API-01) | arch/feature | `docker compose -p fh1709 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access/EndpointMatrixTest.php --compact && bash scripts/check-nginx-template.sh && docker compose -p fh1709 run --rm app ./vendor/bin/pint --test; docker compose -p fh1709 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-10-01 | 10 | 5 | TOK-01, TOK-02, TOK-04, TOK-05, TOK-06 | T-17-75, T-17-76 | Settings section entry (TOK-04) | arch/feature | `docker compose -p fh1710 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Settings/ApiAccessPageTest.php tests/Feature/Settings/SettingsShellTest.php --compact; docker compose -p fh1710 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-10-02 | 10 | 5 | TOK-01, TOK-02, TOK-04, TOK-05, TOK-06 | T-17-75, T-17-76 | Manual topic and updates in en/sk/pl (documentation rule) | arch/feature | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/manual tests/js/help --testTimeout=30000" && docker compose -p fh1710 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Manual --compact && docker compose -p fh1710 run --rm app ./vendor/bin/pint --test; docker compose -p fh1710 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-11-01 | 11 | 6 | API-04, API-05, CAP-02, CAP-03 | T-17-41, T-17-43 | To-do capabilities (API-04, API-05, CAP-02) | arch/feature | `docker compose -p fh1711 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/ApiParityTest.php tests/Unit/Api tests/Unit/Arch/ApiArchTest.php --compact; docker compose -p fh1711 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-11-02 | 11 | 6 | API-04, API-05, CAP-02, CAP-03 | T-17-41, T-17-43 | Matrix rows and To-do module tests (CAP-03, API-05) | arch/feature | `docker compose -p fh1711 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access/EndpointMatrixTest.php tests/Feature/Todo --compact && docker compose -p fh1711 run --rm app ./vendor/bin/pint --test; docker compose -p fh1711 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-12-01 | 12 | 6 | API-04, API-05, CAP-02, CAP-03 | T-17-42, T-17-77 | Shopping capabilities and resources (API-04, API-05, CAP-02) | arch/feature | `docker compose -p fh1712 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/ApiParityTest.php tests/Unit/Api tests/Unit/Arch --compact; docker compose -p fh1712 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-12-02 | 12 | 6 | API-04, API-05, CAP-02, CAP-03 | T-17-42, T-17-77 | Matrix rows and Shopping module tests (CAP-03, API-05) | arch/feature | `docker compose -p fh1712 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access/EndpointMatrixTest.php tests/Feature/Shopping --compact && docker compose -p fh1712 run --rm app ./vendor/bin/pint --test; docker compose -p fh1712 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-13-01 | 13 | 6 | API-04, API-02, API-05, CAP-02 | T-17-45, T-17-46 | Recipes capabilities and resources (API-04, API-05, CAP-02) | arch/feature | `docker compose -p fh1713 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/ApiParityTest.php tests/Unit/Api tests/Unit/Arch --compact` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-13-02 | 13 | 6 | API-04, API-02, API-05, CAP-02 | T-17-45, T-17-46 | Matrix rows and Recipes module tests incl. AI limit (API-02, API-05) | arch/feature | `docker compose -p fh1713 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access tests/Feature/Recipes --compact && docker compose -p fh1713 run --rm app ./vendor/bin/pint --test; docker compose -p fh1713 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-14-01 | 14 | 7 | API-04, CAP-02, CAP-03 | T-17-49, T-17-50 | Owner-side capabilities and the arch boundary (API-04, CAP-02) | arch/feature | `docker compose -p fh1714 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Modules/WishlistApiTest.php tests/Unit/Arch tests/Unit/Api --compact` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-14-02 | 14 | 7 | API-04, CAP-02, CAP-03 | T-17-49, T-17-50 | Giver-side capabilities with 404 for hidden wishes (API-04, CAP-03) | arch/feature | `docker compose -p fh1714 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Modules/WishlistApiTest.php tests/Feature/Api/ApiParityTest.php tests/Unit/Arch --compact` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-14-03 | 14 | 7 | API-04, CAP-02, CAP-03 | T-17-49, T-17-50 | Leak suite as API actor and matrix rows (CAP-03, locked test decision) | arch/feature | `docker compose -p fh1714 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access tests/Feature/Wishlist tests/Unit/Arch --compact && docker compose -p fh1714 run --rm app ./vendor/bin/pint --test; docker compose -p fh1714 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-15-01 | 15 | 7 | API-04, API-02, CAP-02, CAP-03 | T-17-53, T-17-54 | Finance reads with masked resources and the arch allowlist (API-04, API-02, CAP-02) | arch/feature | `docker compose -p fh1715 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Modules/FinanceApiTest.php tests/Unit/Arch tests/Unit/Api --compact; docker compose -p fh1715 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-15-02 | 15 | 7 | API-04, API-02, CAP-02, CAP-03 | T-17-53, T-17-54 | Finance writes with the delete grant (API-04, CAP-02) | arch/feature | `docker compose -p fh1715 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Modules/FinanceApiTest.php tests/Feature/Api/ApiParityTest.php tests/Unit/Arch tests/Unit/Api --compact; docker compose -p fh1715 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-15-03 | 15 | 7 | API-04, API-02, CAP-02, CAP-03 | T-17-53, T-17-54 | Finance leak suite as API actor and matrix rows (CAP-03) | arch/feature | `docker compose -p fh1715 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access tests/Feature/Finance tests/Unit/Arch --compact && docker compose -p fh1715 run --rm app ./vendor/bin/pint --test; docker compose -p fh1715 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-16-01 | 16 | 8 | API-04, API-03, TOK-06, CAP-03 | T-17-57, T-17-58 | Health records capabilities and resources (API-04, TOK-06, CAP-03) | arch/feature | `docker compose -p fh1716 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Modules/HealthRecordsApiTest.php tests/Feature/Api/ApiParityTest.php tests/Unit/Arch tests/Unit/Api --compact` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-16-02 | 16 | 8 | API-04, API-03, TOK-06, CAP-03 | T-17-57, T-17-58 | Medical leak scenarios as API actor, log scan, matrix rows (API-03, CAP-03) | arch/feature | `docker compose -p fh1716 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access tests/Feature/Health tests/Unit/Arch --compact && docker compose -p fh1716 run --rm app ./vendor/bin/pint --test; docker compose -p fh1716 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-17-01 | 17 | 9 | API-04, API-05, API-02, TOK-06 | T-17-62, T-17-63 | Documents, files, text, search and exports (API-04, TOK-06) | arch/feature | `docker compose -p fh1717 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/Modules/HealthDocumentsApiTest.php tests/Feature/Api/Modules/HealthApiLeakTest.php tests/Unit/Arch tests/Unit/Api --compact` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-17-02 | 17 | 9 | API-04, API-05, API-02, TOK-06 | T-17-62, T-17-63 | AI runs and review under the AI limit; matrix rows; parity complete (API-02, API-05) | arch/feature | `docker compose -p fh1717 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Access tests/Feature/Health tests/Unit/Arch --compact && docker compose -p fh1717 run --rm app ./vendor/bin/pint --test; docker compose -p fh1717 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-18-01 | 18 | 10 | API-06, CAP-01 | T-17-67, T-17-68 | Exporter, rule mapper, command and committed description (API-06, CAP-01) | arch/feature | `docker compose -p fh1718 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/OpenApiTest.php --compact && docker compose -p fh1718 run --rm app php artisan api:openapi --check; docker compose -p fh1718 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-18-02 | 18 | 10 | API-06, CAP-01 | T-17-67, T-17-68 | Admin download route and link (API-06) | arch/feature | `docker compose -p fh1718 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/OpenApiTest.php tests/Feature/Access/EndpointMatrixTest.php tests/Feature/Api/ApiParityTest.php tests/Feature/Settings/ApiAccessPageTest.php --compact && docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/settings tests/js/i18n-phase17.test.js --testTimeout=30000" && docker compose -p fh1718 run --rm app ./vendor/bin/pint --test; docker compose -p fh1718 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-19-01 | 19 | 11 | CAP-04, API-06 | T-17-69, T-17-70 | Strict parity without pending (CAP-04) | arch/feature | `docker compose -p fh1719 run --rm app php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/ApiParityTest.php tests/Unit/Api --compact && docker compose -p fh1719 run --rm app ./vendor/bin/pint --test; docker compose -p fh1719 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-19-02 | 19 | 11 | CAP-04, API-06 | T-17-69, T-17-70 | Cached run, API documentation in the manual, full local gate (API-06, phase gate) | arch/feature | `bash scripts/verify-api-cached.sh && docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run --testTimeout=30000 && npm run build" && docker compose -p fh1719 run --rm app ./vendor/bin/pint --test && docker compose -p fh1719 run --rm app php -d memory_limit=1G ./vendor/bin/pest --compact && docker compose -p fh1719 run --rm app php artisan api:openapi --check && bash scripts/check-nginx-template.sh && bash scripts/check-compose.sh; docker compose -p fh1719 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |
| 17-19-03 | 19 | 11 | CAP-04, API-06 | T-17-69, T-17-70 | Owner review and click-through (orchestrator checkpoint) | checkpoint | `docker compose -p fh1719 run --rm app php artisan api:openapi --check; docker compose -p fh1719 down -v` | ❌ W0 (created by the task, TDD) | ⬜ pending |

*Status: ⬜ pending · ✅ green · ❌ red · ⚠️ flaky*

### Requirement to test map

| Req | Behavior | Tests (plan) |
|-----|----------|--------------|
| CAP-01 | One definition generates routes and the description | `tests/Unit/Api/RegistryIntegrityTest.php` (17-04), route:cache case in `SessionlessTest` (17-07), `tests/Feature/Api/OpenApiTest.php` (17-18) |
| CAP-02 | Handlers only use services/Query classes | `tests/Unit/Arch/ApiArchTest.php` (17-04), extraction tests `TaskQueryTest`, `RecipeImportQueryTest`, `WishQueryTest` (17-02, 17-03), module arch allowlists (17-14, 17-15, 17-16) |
| CAP-03 | Scope AND live level AND record visibility | `CapabilityRunnerTest` (17-06), `TokenLifecycleTest` (17-07), `ApiMatrixTest` (17-09), module leak tests (17-11 to 17-17) |
| CAP-04 | Parity tripwire | `tests/Feature/Api/ApiParityTest.php` (17-04 red then pending, strict in 17-19) |
| TOK-01 | Admin creates token with name, scopes, lifetime, delete | `PassportSpikeTest` (17-01), `ApiTokenServiceTest` (17-05), `ApiAccessPageTest`, `ApiAccess.test.js` (17-08) |
| TOK-02 | Unlimited sensitive warning | `tests/js/settings/ApiAccess.test.js` (17-08) |
| TOK-03 | List with scopes/created/last used; immediate revoke | `ApiTokenServiceTest` (17-05), `TokenLifecycleTest` (17-07), `ApiAccessPageTest` (17-08) |
| TOK-04 | Admin only, recent re-auth, e-mail notice | `ApiTokenServiceTest`, `ApiTokenNoticeTest` (17-05), `ApiAccessPageTest` + EndpointMatrix rows (17-08) |
| TOK-05 | Kill switch all / sensitive, disconnect all | `ApiAccessTest` (17-06), `TokenLifecycleTest` (17-07), `ApiAccessPageTest` (17-08) |
| TOK-06 | Health/finance off by default, health read/write/documents | `ApiScopesTest` (17-01), `ApiAccess.test.js` (17-08), `HealthRecordsApiTest`, `HealthDocumentsApiTest` (17-16, 17-17) |
| API-01 | Bearer only, sessionless, JSON, no-store | `SessionlessTest` (17-07), nginx check (17-09) |
| API-02 | Per-token throttles, stricter sensitive and AI | `ThrottleTest` (17-07), `RecipesApiTest` (17-13), `FinanceApiTest` (17-15), `HealthAiApiTest` (17-17) |
| API-03 | Audit before handler, fail closed, ids only | `CapabilityRunnerTest` with `FailingAuditLogger` (17-06), `ApiLogLeakTest` (17-07), `HealthApiLogScanTest` (17-16) |
| API-04 | Capabilities for all six modules | `TodoListApiTest`, `TodoApiTest`, `ShoppingApiTest`, `RecipesApiTest`, `WishlistApiTest`, `FinanceApiTest`, `HealthRecordsApiTest`, `HealthDocumentsApiTest`, `HealthAiApiTest` (17-09 to 17-17) |
| API-05 | Never exposed routes, delete grant, AI within limit | `ApiParityTest` exclusions (17-04, 17-08), runner delete case (17-06), module delete cases (17-11 to 17-17) |
| API-06 | OpenAPI + API documentation | `OpenApiTest` + `api:openapi --check` (17-18), manual coverage tests (17-10, 17-19) |

---

## Wave 0 Requirements

Test scaffolds are created inside the tasks that need them (TDD, RED first), not in a separate wave:

- [ ] `tests/Support/PassportKeys.php` + `tests/bootstrap.php` hook + `PASSPORT_KEYS_PATH` in `phpunit.xml`: throwaway RSA keys, no PEM committed (17-01 Task 2)
- [ ] `tests/Support/ApiActor.php`: real tokens for any role through `ApiTokenService::issue()` (17-05 Task 1)
- [ ] `tests/Support/Api/FakeHandler.php`, `ThrowingHandler.php` (17-06 Task 2)
- [ ] Bearer rows in `tests/Feature/Access/EndpointMatrixTest.php` (17-07 Task 2) and `tests/Support/ApiMatrix.php` literal levels (17-09 Task 2)
- [ ] API actor adapters: `WishlistPrivacy::captureApi` (17-14), `FinancePrivacy::captureApi` (17-15), `tests/Support/MedicalApiPrivacy.php` (17-16)
- [ ] `scripts/verify-api-cached.sh` (17-19 Task 2)

---

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Test Instructions |
|----------|-------------|------------|-------------------|
| Key storage on the servers | TOK-01 | Owner-only server action (secret mount per stack) | 17-01 Task 3 checkpoint |
| Admin click-through (create with re-auth, e-mail received, own levels per scope, warning, revoke, kill switch, disconnect all, audit entries) at 360/820/1280 px, sk and pl | TOK-01..TOK-06 | Visual and e-mail delivery; staging deploy only on owner request | 17-19 Task 3 checkpoint, step B |
| Native review of SK/PL drafts (UI, help, manual, e-mail, audit labels, API errors) | docs rule | Language quality | 17-19 Task 3 checkpoint, step C |
| Provisional exclusions and open questions | API-05 | Owner decision | 17-19 Task 3 checkpoint, steps A and D |

---

## Validation Sign-Off

- [x] All tasks have `<automated>` verify or Wave 0 dependencies
- [x] Sampling continuity: no 3 consecutive tasks without automated verify
- [x] Wave 0 covers all MISSING references (scaffolds created in the tasks listed above)
- [x] No watch-mode flags
- [x] Feedback latency < 120s per task (full gate only in 17-19)
- [x] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
