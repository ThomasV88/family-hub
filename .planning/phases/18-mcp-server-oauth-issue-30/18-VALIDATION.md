---
phase: 18
slug: mcp-server-oauth-issue-30
status: draft
nyquist_compliant: true
wave_0_complete: false
created: 2026-12-04
---

# Phase 18 — Validation Strategy

> Per-phase validation contract for feedback sampling during execution. Source: `18-RESEARCH.md` section "Validation Architecture", mapped onto plans 18-01 to 18-15 (6 waves, at most four plans per wave, disjoint `files_modified` inside a wave). 18-15 is the final gate.

---

## Test Infrastructure

| Property | Value |
|----------|-------|
| **Framework** | Pest 4.7 on PHPUnit 12 (Postgres `family_hub_test`, `RefreshDatabase`), Vitest 5 for Vue (axe helper), Laravel `route:cache`/`config:cache` runs |
| **Config file** | `phpunit.xml`, `tests/Pest.php`, `tests/bootstrap.php` (throwaway Passport keys via `tests/Support/PassportKeys.php`), `vitest.config.*` |
| **Test wrapper** | `scripts/docker-test.sh <project> <command...>` (created in 18-01 Task 1): runs the command in `docker compose -p <project> run --rm app`, always `down -v`, keeps the exit code. Project names are unique per plan (`fh18NN`); 18-02 and 18-03 fall back to direct compose calls if they run before the script exists. |
| **Quick run command** | `bash scripts/docker-test.sh fh18NN sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth tests/Feature/Mcp --compact && ./vendor/bin/pint --test"` |
| **Full suite command** | `bash scripts/docker-test.sh fh1815 php -d memory_limit=1G ./vendor/bin/pest --compact` + `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run --testTimeout=30000 && npm run build"` + `bash scripts/verify-api-cached.sh` + `bash scripts/verify-oauth-cached.sh` + `php artisan api:openapi --check` + `php artisan mcp:tools --check` + Pint + `scripts/check-*.sh` |
| **Estimated runtime** | quick ~60-150 s per task; full ~20-30 min (18-15 only) |

---

## Sampling Rate

- **After every task commit:** the task's `<automated>` command below (targeted Pest/Vitest files plus the neighbouring suites the task can break).
- **After every plan wave:** `tests/Feature/Oauth`, `tests/Feature/Mcp`, `tests/Feature/Api`, `tests/Feature/Access/EndpointMatrixTest.php`, `tests/Feature/Api/ApiParityTest.php`, and for waves 3-5 the Vitest folders `tests/js/oauth`, `tests/js/settings`, `tests/js/help`, `tests/js/manual`.
- **Parallel-wave rule:** while plans of one wave run in parallel, the full EndpointMatrixTest and ApiParityTest may fail only on another in-flight plan's routes; each plan checks its own rows with `--filter` and its own parity area file (`app/Api/Parity/oauth.php`, `oauth-authorize.php`, `mcp-transport.php`, `connected-apps.php`, created empty in 18-02). Both must be fully green at the end of each wave and in 18-15.
- **Before `/gsd-verify-work`:** 18-15 Task 1 and Task 2 green on one commit.
- **Max feedback latency:** about 150 seconds per task command.

---

## Per-Task Verification Map

| Task ID | Plan | Wave | Requirement | Threat Ref | Secure Behavior / Task | Test Type | Automated Command | File Exists | Status |
|---------|------|------|-------------|------------|------------------------|-----------|-------------------|-------------|--------|
| 18-01-01 | 01 | 1 | OAUTH-01, OAUTH-02, MCP-01, OPS-01 | T-18-01, T-18-02 | Package, configuration, scope registration, limiters and the test wrapper | feature | `bash scripts/docker-test.sh fh1801 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Unit/Api/ApiScopesTest.php tests/Feature/Api/PassportSpikeTest.php tests/Feature/Api/ThrottleTest.php --compact && ./vendor/bin/pint --test" && bash scripts/docker-test.sh fh1801x sh -c "exit 3"; test $? -eq 3 && test -z "$(docker ps -a -q --filter label=com.docker.compose.project=fh1801x)" && test -z "$(docker volume ls -q --filter label=com.docker.compose.project=fh1801x)"` | W0 (created by the task) | pending |
| 18-01-02 | 01 | 1 | OAUTH-01, OAUTH-02, MCP-01, OPS-01 | T-18-01, T-18-02 | Middleware groups, route files, JSON errors and the /mcp 401 challenge | feature | `bash scripts/docker-test.sh fh1801 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/TransportGroupsTest.php tests/Feature/Api/SessionlessTest.php tests/Feature/Api/ApiAccessTest.php tests/Feature/CacheHeadersTest.php tests/Feature/Access/EndpointMatrixTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-02-01 | 02 | 1 | OAUTH-01, OAUTH-05 | T-18-05, T-18-06 | Migrations and models (ledger columns, client registry, api_access, rotated_at) | feature | `bash scripts/docker-test.sh fh1802 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/OauthSchemaTest.php tests/Feature/Api/Tokens tests/Feature/Api/PassportSpikeTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-02-02 | 02 | 1 | OAUTH-01, OAUTH-05 | T-18-05, T-18-06 | Audit events and labels in en/sk/pl, ApiParity areas | feature | `bash scripts/docker-test.sh fh1802 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/OauthSchemaTest.php tests/Feature/Audit tests/Feature/Api/ApiAuditMetaTest.php tests/Feature/Api/ApiParityTest.php --compact && ./vendor/bin/pint --test" && docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/i18n.test.js --testTimeout=30000"` | W0 (created by the task) | pending |
| 18-03-01 | 03 | 1 | OPS-01 | T-18-08, T-18-09 | nginx locations, service-worker bypass and their tests | feature | `bash scripts/docker-test.sh fh1803 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/OauthNginxConfigTest.php tests/Feature/Api/ApiNginxConfigTest.php --compact && ./vendor/bin/pint --test" && bash scripts/check-nginx-template.sh && docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/pwa/swBypass.test.js tests/js/PwaUpdateBanner.test.js --testTimeout=30000 && npm run build"` | W0 (created by the task) | pending |
| 18-03-02 | 03 | 1 | OPS-01 | T-18-08, T-18-09 | Smoke script and the runbook section with the Cloudflare owner actions | script | `bash -n scripts/smoke-mcp.sh && test -x scripts/smoke-mcp.sh && grep -q "Bot Fight Mode" docs/ops/server.md && grep -q "160.79.104.0/21" docs/ops/server.md && grep -q 'starts_with(http.request.uri.path, "/.well-known/")' docs/ops/server.md && (BASE_URL=http://127.0.0.1:9 bash scripts/smoke-mcp.sh; test $? -ne 0)` | W0 (created by the task) | pending |
| 18-04-01 | 04 | 2 | OAUTH-05, OAUTH-01, MCP-03 | T-18-12, T-18-13 | OauthTokens helper, grant lookup and the OAuth token on REST | feature | `bash scripts/docker-test.sh fh1804 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/OauthOnRestTest.php tests/Feature/Api/TokenLifecycleTest.php tests/Feature/Api/ApiAccessTest.php tests/Feature/Api/SessionlessTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-04-02 | 04 | 2 | OAUTH-05, OAUTH-01, MCP-03 | T-18-12, T-18-13 | OAuth revoke paths, listing and TOK-05 completion | feature | `bash scripts/docker-test.sh fh1804 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/OauthLedgerTest.php tests/Feature/Api/Tokens tests/Feature/Settings/ApiAccessPageTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-04-03 | 04 | 2 | OAUTH-05, OAUTH-01, MCP-03 | T-18-12, T-18-13 | The "API access" permission, access rules, permissions save and staging seed | feature | `bash scripts/docker-test.sh fh1804 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/ApiAccessPermissionTest.php tests/Unit/Arch/ApiAccessWriteScanTest.php tests/Unit/Arch/AdminRoleWriteScanTest.php tests/Feature/Access tests/Feature/Settings tests/Feature/StagingSeedTest.php tests/Feature/StagingDemoSeedTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-05-01 | 05 | 2 | MCP-02, MCP-03, MCP-04 | T-18-17, T-18-18 | Exclusion manifest, exposure and parity invariants | feature | `bash scripts/docker-test.sh fh1805 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Mcp/McpParityTest.php tests/Feature/Api/ApiParityTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-05-02 | 05 | 2 | MCP-02, MCP-03, MCP-04 | T-18-17, T-18-18 | CapabilityTool, FamilyHubServer, via, schemas, throttle and size caps | feature | `bash scripts/docker-test.sh fh1805 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Mcp tests/Feature/Api/CapabilityRunnerTest.php tests/Feature/Api/OpenApiTest.php tests/Feature/Api/ThrottleTest.php tests/Feature/Api/Modules --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-05-03 | 05 | 2 | MCP-02, MCP-03, MCP-04 | T-18-17, T-18-18 | Snapshot generator, fixture and tool documentation | feature | `bash scripts/docker-test.sh fh1805 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Mcp --compact && php artisan mcp:tools --check && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-06-01 | 06 | 2 | OAUTH-02, OAUTH-04, OAUTH-01 | T-18-22, T-18-23 | Redirect allowlist, client registry and the commands | feature | `bash scripts/docker-test.sh fh1806 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Unit/Oauth/RedirectAllowlistTest.php tests/Feature/Oauth/ClientCommandsTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-06-02 | 06 | 2 | OAUTH-02, OAUTH-04, OAUTH-01 | T-18-22, T-18-23 | Metadata and registration endpoints with matrix rows | feature | `bash scripts/docker-test.sh fh1806 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/DiscoveryTest.php tests/Feature/Oauth/RegistrationTest.php tests/Feature/Oauth/TransportGroupsTest.php tests/Feature/Access/EndpointMatrixTest.php tests/Feature/Api/ApiParityTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-07-01 | 07 | 3 | MCP-01, MCP-02, MCP-03, MCP-04, OAUTH-02 | T-18-27, T-18-28 | Routes, controller, JSON-RPC test client and the protocol tests | feature | `bash scripts/docker-test.sh fh1807 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Mcp/ProtocolTest.php tests/Feature/Mcp/McpSessionlessTest.php tests/Feature/Oauth/TransportGroupsTest.php tests/Feature/Api/ApiParityTest.php --compact && php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Access/EndpointMatrixTest.php --filter=mcp --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-07-02 | 07 | 3 | MCP-01, MCP-02, MCP-03, MCP-04, OAUTH-02 | T-18-27, T-18-28 | Visibility, audit, kill switch and the role x scope x module matrix over MCP | feature | `bash scripts/docker-test.sh fh1807 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Mcp --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-08-01 | 08 | 3 | OAUTH-01, OAUTH-03, OAUTH-04 | T-18-32, T-18-33 | Consent scope catalogue and the grant service with e-mail | feature | `bash scripts/docker-test.sh fh1808 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/ConsentTest.php tests/Feature/Notifications --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-08-02 | 08 | 3 | OAUTH-01, OAUTH-03, OAUTH-04 | T-18-32, T-18-33 | Authorize, approve and deny controllers with routes and matrix rows | feature | `bash scripts/docker-test.sh fh1808 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/AuthorizeTest.php tests/Feature/Oauth/ConsentTest.php tests/Feature/Api/ApiParityTest.php --compact && php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Access/EndpointMatrixTest.php --filter=oauth --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-08-03 | 08 | 3 | OAUTH-01, OAUTH-03, OAUTH-04 | T-18-32, T-18-33 | Sign-in round trip (password, Google, TOTP, passkey) and the login prop | feature | `bash scripts/docker-test.sh fh1808 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/LoginReturnTest.php tests/Feature/Auth --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-09-01 | 09 | 3 | MCP-04 | T-18-39, T-18-40 | Storage, service, error codes and runner wiring with REST header | feature | `bash scripts/docker-test.sh fh1809 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api/IdempotencyTest.php tests/Feature/Api/CapabilityRunnerTest.php tests/Feature/Api/Modules tests/Feature/Api/ApiAuditMetaTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-09-02 | 09 | 3 | MCP-04 | T-18-39, T-18-40 | MCP tool argument, required for destructive and finance writes, docs and snapshot | feature | `bash scripts/docker-test.sh fh1809 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Mcp tests/Feature/Api/IdempotencyTest.php tests/Feature/Api/OpenApiTest.php --compact && php artisan api:openapi --check && php artisan mcp:tools --check && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-10-01 | 10 | 3 | OAUTH-03, OAUTH-04 | T-18-43, T-18-44 | Consent page, scope helpers and error page | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/oauth --testTimeout=30000 && npm run build"` | W0 (created by the task) | pending |
| 18-10-02 | 10 | 3 | OAUTH-03, OAUTH-04 | T-18-43, T-18-44 | Login hint, the API access toggle in the permissions tab and its manual section | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/auth/Login.test.js tests/js/settings/PermissionsTab.test.js tests/js/settings/MembersPage.test.js tests/js/manual --testTimeout=30000 && npm run build" && bash scripts/docker-test.sh fh1810 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Manual --compact"` | W0 (created by the task) | pending |
| 18-10-03 | 10 | 3 | OAUTH-03, OAUTH-04 | T-18-43, T-18-44 | Help tips and the i18n parity test | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/help tests/js/i18n-phase18.test.js tests/js/oauth tests/js/settings/PermissionsTab.test.js --testTimeout=30000 && npm run build" && bash scripts/docker-test.sh fh1810 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Help --compact"` | W0 (created by the task) | pending |
| 18-11-01 | 11 | 4 | OAUTH-01, OAUTH-02, OAUTH-03, OAUTH-04, MCP-01, MCP-03 | T-18-47, T-18-48 | Token route, flow helper and token endpoint tests | feature | `bash scripts/docker-test.sh fh1811 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/TokenTest.php --compact && php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Access/EndpointMatrixTest.php tests/Feature/Api/ApiParityTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-11-02 | 11 | 4 | OAUTH-01, OAUTH-02, OAUTH-03, OAUTH-04, MCP-01, MCP-03 | T-18-47, T-18-48 | Rotating refresh repository with grace and reuse detection | feature | `bash scripts/docker-test.sh fh1811 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/RefreshRotationTest.php tests/Feature/Oauth/TokenTest.php tests/Feature/Api/PassportSpikeTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-11-03 | 11 | 4 | OAUTH-01, OAUTH-02, OAUTH-03, OAUTH-04, MCP-01, MCP-03 | T-18-47, T-18-48 | Full end-to-end flow test | feature | `bash scripts/docker-test.sh fh1811 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth tests/Feature/Mcp --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-12-01 | 12 | 4 | OAUTH-05 | T-18-52, T-18-53 | Routes, controller and matrix rows | feature | `bash scripts/docker-test.sh fh1812 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Settings/ConnectedAppsPageTest.php tests/Feature/Access/EndpointMatrixTest.php tests/Feature/Api/ApiParityTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-12-02 | 12 | 4 | OAUTH-05 | T-18-52, T-18-53 | Connected apps page, strings, help tips and tests | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/settings/ConnectedApps.test.js tests/js/i18n-phase18.test.js tests/js/help --testTimeout=30000 && npm run build" && bash scripts/docker-test.sh fh1812 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Settings/ConnectedAppsPageTest.php tests/Feature/Help --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-13-01 | 13 | 5 | OAUTH-03, OAUTH-05, MCP-03 | T-18-56, T-18-57 | Settings section entry and the new manual topic | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/manual --testTimeout=30000" && bash scripts/docker-test.sh fh1813 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Manual tests/Feature/Settings/SettingsShellTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-13-02 | 13 | 5 | OAUTH-03, OAUTH-05, MCP-03 | T-18-56, T-18-57 | Updates to api-access and who-sees-what in en/sk/pl | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run tests/js/manual tests/js/help --testTimeout=30000" && bash scripts/docker-test.sh fh1813 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Manual --compact" && grep -q "Idempotency-Key" resources/manual/en/api-access.json` | W0 (created by the task) | pending |
| 18-14-01 | 14 | 5 | OAUTH-01, OAUTH-05, MCP-01, OPS-01 | T-18-58, T-18-59 | Leak scan, sessionless proofs and kill-switch/revocation matrix | feature | `bash scripts/docker-test.sh fh1814 sh -c "php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth/OauthLogLeakTest.php tests/Feature/Oauth/OauthSessionlessTest.php tests/Feature/Oauth/OauthKillSwitchTest.php --compact && ./vendor/bin/pint --test"` | W0 (created by the task) | pending |
| 18-14-02 | 14 | 5 | OAUTH-01, OAUTH-05, MCP-01, OPS-01 | T-18-58, T-18-59 | Cached routes and config run of the OAuth and MCP suites | script | `bash scripts/verify-oauth-cached.sh` | W0 (created by the task) | pending |
| 18-15-01 | 15 | 6 | OAUTH-01, OAUTH-02, OAUTH-03, OAUTH-04, OAUTH-05, MCP-01, MCP-02, MCP-03, MCP-04, OPS-01 | T-18-62, T-18-63 | Full backend gate (Pest, cached runs, generators, Pint, check scripts) | feature | `bash scripts/docker-test.sh fh1815 sh -c "php -d memory_limit=1G ./vendor/bin/pest --compact && php artisan api:openapi --check && php artisan mcp:tools --check && ./vendor/bin/pint --test" && bash scripts/verify-api-cached.sh && bash scripts/verify-oauth-cached.sh && bash scripts/check-compose.sh && bash scripts/check-nginx-template.sh && bash scripts/check-secrets.sh && bash scripts/check-upload-limit.sh && test "$(git ls-files \| grep -Ec '\.(key\|pem)$')" = 0` | W0 (created by the task) | pending |
| 18-15-02 | 15 | 6 | OAUTH-01, OAUTH-02, OAUTH-03, OAUTH-04, OAUTH-05, MCP-01, MCP-02, MCP-03, MCP-04, OPS-01 | T-18-62, T-18-63 | Frontend gate, local nginx smoke and the owner-action summary | js | `docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npx vitest run --testTimeout=30000 && npm run build" && bash scripts/smoke-mcp-local.sh && test -z "$(docker ps -a -q --filter label=com.docker.compose.project=fh1815n)" && test -f .planning/phases/18-mcp-server-oauth-issue-30/18-15-SUMMARY.md && grep -q "Bot Fight Mode" .planning/phases/18-mcp-server-oauth-issue-30/18-15-SUMMARY.md` | W0 (created by the task) | pending |

---

## Requirement Coverage

| Requirement | Behaviour | Primary tests (plan) |
|-------------|-----------|----------------------|
| OAUTH-01 | Auth code + PKCE S256 only, state required, short-lived access tokens (60 min, 2 min staging), rotating refresh with reuse detection and 10 s grace | `AuthorizeTest` (18-08), `TokenTest`, `RefreshRotationTest`, `FullFlowTest` (18-11), `ApiScopesTest` staging TTL (18-01) |
| OAUTH-02 | Discovery metadata from APP_URL, 401 with `WWW-Authenticate` resource_metadata | `DiscoveryTest` (18-06), `TransportGroupsTest` (18-01), `ProtocolTest` (18-07) |
| OAUTH-03 | Consent after password/Google/TOTP/passkey login, per-module toggles, health/finance unticked, redirect host, re-auth for sensitive scopes, e-mail on every grant | `ConsentTest`, `AuthorizeTest`, `LoginReturnTest` (18-08), `Authorize.test.js` (18-10) |
| OAUTH-04 | Exact redirect URIs only for ChatGPT, Claude, loopback; unknown client gets our error page | `RedirectAllowlistTest`, `RegistrationTest` (18-06), `AuthorizeTest` (18-08), `Authorize.test.js` error page (18-10) |
| OAUTH-05 | Connected apps listed and revocable immediately; disconnect all; kill switch | `OauthLedgerTest` (18-04), `ConnectedAppsPageTest`, `ConnectedApps.test.js` (18-12), `OauthKillSwitchTest` (18-14) |
| MCP-01 | Stateless Streamable HTTP: initialize, notifications/initialized, tools/list, tools/call; 405 GET/DELETE; Origin | `ProtocolTest`, `McpSessionlessTest` (18-07), `OauthSessionlessTest` (18-14) |
| MCP-02 | Names, descriptions, input + output schema, hints, server-side validation, structured + text, pagination, size caps | `CapabilityToolTest`, `ToolsListSnapshotTest` (18-05) |
| MCP-03 | tools/list only what scopes and live levels allow; static descriptions (snapshot) | `ToolVisibilityTest`, `ToolsListSnapshotTest` (18-05), `McpMatrixTest` (18-07) |
| MCP-04 | Actionable errors; idempotency key mandatory for destructive and finance writes | `CapabilityToolTest` (18-05), `IdempotencyTest`, `McpIdempotencyTest` (18-09), `McpParityTest` invariants (18-05) |
| OPS-01 | No new container; nginx locations without access log; SW bypass; Cloudflare owner checklist; keys in secret mount | `OauthNginxConfigTest`, `swBypass.test.js`, smoke script (18-03), self-contained local nginx smoke `scripts/smoke-mcp-local.sh` and check scripts (18-15) |
| Matrix | Every named route has an EndpointMatrix row and a parity entry | `EndpointMatrixTest`, `ApiParityTest` (every plan adding routes) |

---

## Wave 0 Requirements

- [ ] `scripts/docker-test.sh` with trap-based `down -v` on EXIT/INT/TERM (18-01 Task 1)
- [ ] `tests/Feature/Oauth/` and `tests/Feature/Mcp/` directories (18-01, 18-05)
- [ ] `tests/Support/OauthTokens.php` real OAuth JWT minting without HTTP (18-04 Task 1), used by 18-05, 18-07, 18-09, 18-12
- [ ] `tests/Support/McpClient.php` (18-07), `tests/Support/OauthAuthorize.php` (18-08), `tests/Support/OauthFlow.php` (18-11)
- [ ] `tests/Fixtures/mcp-tools.json` snapshot (18-05 Task 3)
- [ ] ApiParity areas `app/Api/Parity/{oauth,oauth-authorize,mcp-transport,connected-apps}.php` (18-02 Task 2)
- [ ] `scripts/verify-oauth-cached.sh` (18-14 Task 2)

Existing infrastructure (phase 17) covers Passport test keys, role fixtures (`tests/Support/Roles.php`, `ApiMatrix.php`), the failing audit logger and the axe helper.

---

## Manual-Only Verifications

| Behavior | Requirement | Why Manual | Test Instructions |
|----------|-------------|------------|-------------------|
| Cloudflare WAF skip rule, Bot Fight Mode, no Access policy | OPS-01 | Owner-only Cloudflare dashboard (DNS token cannot do it); scheduled for phase 19 before the phone test | docs/ops/server.md "MCP and OAuth (Phase 18)", then `BASE_URL=https://<staging host> bash scripts/smoke-mcp.sh` from a phone hotspot |
| Connecting from ChatGPT (iPhone) and Claude to staging | OAUTH-01..05, MCP-01..04 | Real third-party clients and devices | Phase 19 acceptance |
| Native SK/PL wording | documentation rule | Language quality | List in 18-15 SUMMARY |
| Visual check of consent and connected apps at 360/820/1280 px | OAUTH-03, OAUTH-05 | Visual | Staging click-through after the orchestrator's push to develop |

---

## Validation Sign-Off

- [x] All tasks have `<automated>` verify
- [x] Sampling continuity: no 3 consecutive tasks without automated verify
- [x] Wave 0 covers all MISSING references
- [x] No watch-mode flags
- [x] Feedback latency < 150 s per task
- [x] `nyquist_compliant: true` set in frontmatter

**Approval:** pending
