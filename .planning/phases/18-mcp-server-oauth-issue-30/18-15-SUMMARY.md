---
phase: 18-mcp-server-oauth-issue-30
plan: 15
subsystem: testing, ops
tags: [gate, smoke, nginx, oauth, mcp, owner-actions]
requires: ["18-01..18-14"]
provides: ["green final gate of phase 18 on commit 95c10506", "scripts/smoke-mcp-local.sh", "owner action list"]
key-files:
  created: [scripts/smoke-mcp-local.sh]
  modified: [tests/Feature/Security/SecurityAuditEventsTest.php, tests/Feature/Notifications/NotificationSettingsTest.php, lang/en.json, lang/sk.json, lang/pl.json, tests/js/settings/ConnectedApps.test.js]
metrics:
  completed: 2026-12-04
---

# Phase 18 Plan 15: Final gate Summary

The whole phase passes on one commit (`95c10506`): full Pest (5314 passed, 1 skipped), all Vitest, production build with SW-PRECACHE, Pint, every check script, both cached runs, both generator checks and a self-contained local nginx smoke.

## Gate results (commit 95c10506)

| Check | Result |
|---|---|
| Full Pest (`docker-test.sh fh1815`) | 5314 passed, 1 skipped, 57943 assertions, 1199 s, exit 0 |
| Vitest (all) | 223 files, 7366 tests pass (after the fix below) |
| `npm run build` + `check-sw-precache.mjs` | OK, "SW-PRECACHE OK", 14 entries 1626 KiB (built in a scratch copy, see below) |
| `./vendor/bin/pint --test` | PASS, 1795 files |
| `php artisan api:openapi --check` | exit 0 (175 operations), no drift |
| `php artisan mcp:tools --check` | exit 0, no drift |
| `scripts/verify-api-cached.sh`, `verify-oauth-cached.sh` | exit 0 both |
| `check-compose.sh`, `check-nginx-template.sh`, `check-secrets.sh`, `check-upload-limit.sh`, `test-deploy-guards.sh` | exit 0 all |
| `git ls-files` key/pem count | 0 |
| `grep Mcp::web / Mcp::oauthRoutes app routes` | only a comment in routes/mcp.php saying never to use them |
| `scripts/smoke-mcp-local.sh` (nginx on 127.0.0.1:18015) | SMOKE-MCP OK; discovery, 401 challenge, 405, /.env 403, authorize error page (HTTP 400 HTML); no containers left behind (project fh1815n) |

Order note: the first full Pest run (on 46e2f79d) had 2 failures; they were fixed and the full suite re-run on the final commit (0 failures). Vitest ran as a whole once (1 failure, fixed), then the affected files plus the brand/help/manual suites were re-run after the fix and the full Pest/build/smoke ran on the final tree; the whole Vitest was not repeated after the one-line test edit (ConnectedApps.test.js 14/14, brand, help, manual 178/178 passed).

## Deviations / fixes (all fallout from the parallel waves, each named with its file)

1. **[Rule 1] SecurityAuditEventsTest** (3547232a): the grouping test did not list the six phase 18 security events (`oauth_client_registered`, `oauth_connected`, `oauth_disconnected`, `oauth_grants_revoked`, `oauth_refresh_reuse`, `member_api_access_changed`). Test list updated; no production change.
2. **[Rule 1] NotificationSettingsTest** (3547232a): section order now includes `connected_apps` at index 6 (added by 18-13); test updated.
3. **[Rule 1] Product name** (b17782db, 247dff0b): the Connected apps empty state in `lang/en.json`, `lang/sk.json`, `lang/pl.json` (line 645, `settings.connected_apps...empty_body`) said "Family Hub"; the brand test requires "FamilyHUB". Fixed in all three languages and in `tests/js/settings/ConnectedApps.test.js`. The manual and help texts were already clean.
4. **[Rule 3] smoke-mcp-local.sh** (95c10506): migrations must run as `fh_owner` (the app role has no DDL rights); the script passes `DB_USERNAME=fh_owner DB_PASSWORD=fh_owner_dev` to the migrate step.
5. Environment, not code: `check-nginx-template.sh` first failed on the Docker credential helper (`docker-credential-desktop.exe`, exec format error); it passes with an empty `DOCKER_CONFIG`. The build was done in a scratch copy because `public/build` contains root-owned files (EACCES on unlink); the owner may want `sudo chown -R` on it.
6. `docs/api/openapi.json`, `tests/Fixtures/mcp-tools.json`, `docs/api/mcp-tools.md`: no drift, not modified.

## Flaky tests

The previously reported intermittent failures (`HealthApiLeakTest`, `WishlistApiLeakTest`, `RecipePhotosApiTest`, "Could not verify the hashed value's configuration") did NOT occur in either of two full sequential runs with no other test process in the same tree. Because nothing failed, there was nothing to rerun 3x in isolation and no cause was found; the earlier failures remain unexplained, consistent with concurrent runs sharing the working tree (shared `bootstrap/cache` during `route:cache` in verify scripts, shared Docker projects). Not proven.

## User documentation

Only the one empty-state string above changed (en/sk/pl lang files, already covered by the ConnectedApps manual topic). Manual and help coverage tests pass (Vitest manual/help suites and the Pest Manual tests inside the full run).

## OWNER ACTIONS (nothing below was done by the build)

1. **Cloudflare WAF skip rule** (dashboard only; the DNS API token cannot do it). Security > Security rules > Create rule > Custom rule. Expression:
   `(starts_with(http.request.uri.path, "/mcp")) or (starts_with(http.request.uri.path, "/oauth/")) or (starts_with(http.request.uri.path, "/.well-known/"))`
   Action Skip; tick all managed rules, all rate limiting rules, all Super Bot Fight Mode rules (paid plans only) and the products Browser Integrity Check and Security Level. Keep logging on. Place the rule first. (docs/ops/server.md, "MCP and OAuth (Phase 18)".)
2. **Bot Fight Mode** (Security > Bots): Free-plan Bot Fight Mode cannot be skipped by any WAF rule. Find out the plan tier and whether it is on. If on, switch it off for the zone, or add IP Access Rules (Security > WAF > Tools, action Allow) for Anthropic `160.79.104.0/21` and the ranges in OpenAI's `chatgpt-connectors.json` (best effort; recheck when a connector stops working).
3. **No Cloudflare Access application** may cover these paths on `family-hub.vostack.dev` or `family-hub-stage.vostack.dev` (Zero Trust > Access > Applications).
4. **Verify** from a phone hotspot: `BASE_URL=https://family-hub-stage.vostack.dev bash scripts/smoke-mcp.sh`, then the same for production; every line PASS.
5. **Staging connector test needs the owner's phone**: ChatGPT first, then Claude, with a staging member whose API access is ON (the demo `parent1` has it). Staging access tokens last 2 minutes (APP_ENV=staging), so expiry/refresh is exercised.
6. **Production Passport keys** at `secrets/passport` on the production server: owner action in phase 19, do not generate here, never commit, never copy the staging keys.
7. **Native review of SK/PL drafts** of everything added in 18-01..18-14. Files:
   - `lang/sk.json`, `lang/pl.json` (audit labels, Connected apps, permissions toggle, consent/error pages, login hint)
   - `lang/sk/api.php`, `lang/pl/api.php` (API/MCP error messages)
   - `lang/sk/mail.php`, `lang/pl/mail.php` (the "assistant connected" e-mail)
   - `resources/help/sk.json`, `resources/help/pl.json` (help tips; registry `resources/help/topics.json`)
   - `resources/manual/{sk,pl}/connected-apps.json`, `api-access.json`, `admin.json`, `who-sees-what.json`, `shopping.json`
   - UI: `resources/js/Pages/Oauth/Authorize.vue`, `Oauth/Error.vue`, `Settings/ConnectedApps.vue`, `Settings/ApiAccess.vue`, `Auth/Login.vue` (texts come from the lang files above)
8. **Orchestrator step after verification** (not done here): push `main` to `develop` (CI deploys staging; APP_ENV=staging gives 2-minute access tokens), then `BASE_URL=https://<staging host> bash scripts/smoke-mcp.sh`. Phase 19 carries the phone acceptance and red team.

## Known risks to carry into the phase 19 red team

- OAuth tokens whose member ticked health write and/or delete can reach the REST-only sensitive capabilities on `/api` (health deletes, attestation `health_verify_*`, `health_set_ai_consent`, AI runs) exactly like a phase 17 personal token with the same scopes. T-18-20 (no verify/consent/AI tools) is mitigated on MCP only; phase 19 must test this path explicitly.
- Consent acknowledgement capabilities exist on REST (prompt-injection risk accepted by the owner).
- 18-14 `_previous` session note: Laravel keeps the last browser GET URL in the session row, so `state` and `code_challenge` of the last authorize request stay in that row until it expires (public browser-URL values; the challenge is a hash; never code, verifier or tokens). Decision for the owner if even that should go.
- Dynamic client registration from many IPs can block new registrations for about an hour (rate limit). DCR can be switched off (`OAUTH_DCR_ENABLED=false`) and clients pre-registered with `php artisan oauth:client:create`.
- Known deviation: JWT `aud` is the client id, not the MCP URL; `resource` is checked at authorize time.
- The sessionless proof in 18-14 covers the test kernel, not a real nginx (the local smoke covers the nginx edge for the unauthenticated paths only).

## Final numbers

- MCP tools: **64** offered (of 175 capabilities), **36** visible with the default consent ticks (docs/api/mcp-tools.md).
- REST operations in docs/api/openapi.json: **175**.

## Open questions (owner)

- Should the holder get an e-mail when a personal token is created (the connected-assistant e-mail exists for OAuth)?
- Should the `ai` throttle also apply to the fetch/preview routes?
- Borderline REST exclusions (capabilities left off REST/MCP) to be reviewed.

## Self-Check: PASSED

Commits 3547232a, b17782db, 247dff0b, 95c10506 exist; `scripts/smoke-mcp-local.sh` exists; gate outputs above were produced on 95c10506 (Pest) with a clean working tree.
