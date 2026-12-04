---
phase: 18-mcp-server-oauth-issue-30
plan: 12
subsystem: settings-connected-apps
tags: [oauth, settings, help, i18n]
requirements: [OAUTH-05]
commits: [40497a26, task-2-commit]
---

# Phase 18 Plan 12: Settings > Connected apps Summary

Members with API access list and disconnect their own connected assistants; the admin sees everyone's and has "Disconnect all assistants" (personal tokens untouched); revoked rows stay visible 30 days.

## Planner decisions implemented
P18-61 to P18-64 and P18-63b as planned. Notes:
- Routes `settings.connected_apps` (GET), `.destroy` (DELETE, 404 for foreign or unknown ids, idempotent for already revoked), `.revoke_all` (POST, admin). Grant resolved in the controller; revocation via `ApiTokenService::revokeOauth` / `revokeAllOauth`.
- Props: `apps` (plain arrays, `holder` only for the admin), `isAdmin`, `sections`. JSON-scan test proves no client id, token id, redirect path or `mcp:use`.
- Page is NOT in `SettingsSections` (reachable by URL only until 18-13 adds the Settings entry and the manual topic). Lang key `settings.section.connected_apps` is ready for it.
- Disconnect-all confirm button label is "Disconnect them all" (differs from the page button so the two are distinguishable).
- Reworded `settings.api.disconnect_intro/_confirm_body/_confirm/_keep`, `toast.revoked_all` and help tip `api.disconnect_all` (en/sk/pl) to cover assistants (TOK-05); keys unchanged.
- Help: new tips `connected_apps.list` and `connected_apps.disconnect_all` (screen `connected_apps`, new screen name in the three help files).

## Deviations
- [Rule 3] `tests/js/settings/ApiAccess.test.js` updated for the reworded confirm label ("Revoke all and disconnect").
- Test-helper detail: after an API-guard request the default guard must be reset (`shouldUse('web')`) before `actingAs`; done in the test file only.
- `app/Api/Parity/connected-apps.php` already existed as an empty placeholder (18-06); filled in.

## Verification
- Pest: ConnectedAppsPageTest (8), then Settings, Help, Manual, EndpointMatrixTest, ApiParityTest, Unit together: 1791 passed, 1 skipped. Pint whole repo PASS (1792 files; it failed mid-run only on plan 18-11's in-flight files, which were fixed on their side later).
- Vitest: tests/js/settings, i18n-phase18, i18n, help, manual: 576 passed in 32 files, includes axe en/sk/pl for member, admin and empty views. `npm run build` OK (no root-owned public/build problem this time).
- NOT verified: mobile layout at 360/390 px in a running app (no browser run; layout reuses the TokenList flex/grid patterns with wrapping); the OAuth "next call fails" is tested through the REST `/api/v1/me` with a minted OAuth token, not through /mcp.

## User documentation
- Help tips: done in en/sk/pl (`connected_apps.list`, `connected_apps.disconnect_all`, reworded `api.disconnect_all`).
- Manual topic and Settings entry: manual: 18-13. No `resources/manual/` files touched. HelpCoverage and ManualCoverage tests green.

## SK/PL drafts for native review
All `settings.connected_apps.*` strings and `settings.section.connected_apps` in lang/sk.json and lang/pl.json; the reworded `settings.api.disconnect_intro`, `disconnect_confirm_body`, `disconnect_confirm`, `disconnect_keep`, `toast.revoked_all` in sk/pl; help texts `connected_apps.list`, `connected_apps.disconnect_all`, reworded `api.disconnect_all` and the screen label `connected_apps` in resources/help/sk.json and pl.json.

## Known Stubs
None.

## Threat Flags
None beyond T-18-52..55 (mitigated: ownership 404, JSON scan, CSRF via web group, confirmation dialog).

## Self-Check: PASSED
