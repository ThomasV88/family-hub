---
phase: 18-mcp-server-oauth-issue-30
plan: 13
subsystem: settings-manual
tags: [manual, settings, i18n, oauth]
requirements: [OAUTH-03, OAUTH-05, MCP-03]
commits: [635e0c71]
---

# Phase 18 Plan 13: Connected apps in Settings and the manual Summary

Settings entry "Connected apps" for members who may use the API, a new manual topic `connected-apps` (en/sk/pl) and updates to `api-access` and `who-sees-what`.

## Decisions implemented
- P18-65: `connected_apps` section in `SettingsSections` (`mayUseApi()` and `Route::has`), after `api_access`, icon `key-round` (already in the icon maps, so no JS change; no `plug` icon exists there).
- P18-66: topic `connected-apps` (category account, order 66, `covers settings:connected_apps`), sections what, who-can, connect-chatgpt, connect-claude, consent, what-it-can-do, safety, disconnect, troubleshooting. States plainly: what an assistant can and cannot do (table plus REST-only list), who can connect, Health and Finance off by default and separate, delete a separate opt-in, withdrawing consent, prompt-injection warning, shared list e-mail budget (assistants cannot e-mail a list; API programs and the app share one hourly/daily budget), re-authentication and the e-mail on grant, refresh-reuse disconnect.
- P18-67: `api-access` (list-revoke: Disconnect all also disconnects assistants; kill-switch: applies to assistants; using-the-api: `Idempotency-Key` and OAuth tokens work on REST) and `who-sees-what` (api-tokens extended). Section ids and counts unchanged. `admin.json` untouched.

## Touched resources/manual files
en/sk/pl `connected-apps.json` (new), `api-access.json`, `who-sees-what.json`. The sk and pl files are drafts for native review. Points to check: "Pripojené aplikácie"/"Połączone aplikacje" naming, "Zapis/Odczyt", "Odmów/Zamietnuť", the term "prompt injection" kept in English.

## Deviations
- [Rule 3] The non-admin topic may not link admin pages (ManualCoverage), so Settings > Members and the Audit log are plain text in `connected-apps`.
- [Rule 1] Six existing page tests pinned `sections` to 10 for an admin (Audit, AiCalls, Members, AiAgents, Finance AccountAdmin, HelpAdmin); raised to 11 for the new entry. Not in the plan's files_modified.
- Help tips were not changed (18-10 and 18-12 already added them); no new field or button here.

## Verification
- Vitest (tests/js/manual, help, i18n-phase18, settings; includes axe for Settings pages): 31 files, 557 passed.
- Pest: tests/Feature/Manual + Settings + Shopping/UnitSettingsTest: 117 passed; Audit, Finance/AccountAdminTest, Help, Shopping/SettingsPageTest, ApiParityTest: 120 passed. SettingsShellTest has two new tests (admin and API-access member see it, member without does not; placement after api_access). Pint on my paths: PASS.
- Docker project fh1813, `down -v` by the script, empty DOCKER_CONFIG dir used. No `npm run build` needed.

## Not verified / notes
- One combined Pest run (Manual, Settings, Help, Audit, Finance, Shopping, ApiParity) showed 323 failures "Could not verify the hashed value's configuration" (hashing config, seen in Shopping/UnitSettingsTest); the same files passed in smaller runs right after. Probable cause is concurrent work of plan 18-14 or run load; not reproduced, not investigated.
- Whole-repo Pint failed on `tests/Feature/Oauth/OauthLogLeakTest.php`, an uncommitted file of plan 18-14 (not mine).
- Not run: full Pest suite; Vitest outside the listed folders.
- A child with no sign-in and a guest-preset member are covered by the `mayUseApi()` rule (tested via `api_access` false), not by separate test cases.

## Known Stubs
None.

## Self-Check: PASSED (files exist, commit 635e0c71 present)
