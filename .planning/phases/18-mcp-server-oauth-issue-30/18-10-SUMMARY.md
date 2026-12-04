---
phase: 18-mcp-server-oauth-issue-30
plan: 10
subsystem: oauth-ui
tags: [oauth, consent, vue, help, i18n]
requirements: [OAUTH-03, OAUTH-04]
commits: [dac7b0db, 0c3e9727]
---

# Phase 18 Plan 10: Consent, error, login hint and API access toggle Summary

Consent page (per-module read/write, sensitive block and delete unticked and separate), OAuth error page, login hint for assistant sign-ins, and the "AI assistants (API access)" switch in the permissions tab with its manual section and five green help tips, all in en/sk/pl.

## What was built
- `resources/js/Oauth/consentScopes.js`: pure helpers (initial selection, write implies read, delete needs write, sensitive and re-auth detection, submit list).
- `resources/js/Pages/Oauth/Authorize.vue` against the 18-08 props contract: member, app name and redirect host from props only (T-18-43), warning-wrapped delete, Allow disabled with nothing ticked, `router.post(approveUrl, { auth_token, scopes })`, `router.delete(denyUrl, { data: { auth_token } })`. The 423 re-auth is handled by the global stale gate wrapping `router.visit` (no page code); a test proves a 423 opens the gate.
- `resources/js/Pages/Oauth/Error.vue`: per-code text, back link (`rel="noreferrer"`) only with `returnUrl`, home link.
- `Login.vue`: `oauthReturn` prop and hint. `PermissionsTab.vue`: `api_access` in the same form and PUT; admin shown checked and disabled with "Administrators always have it"; hidden when `member.isChild`; presets only touch the six levels.
- Help topics `oauth.scopes`, `oauth.sensitive`, `oauth.delete`, `oauth.redirect_host` (area account, screen `oauth_consent`) and `permissions.api_access` (settings / members_permissions).

## Planner decisions implemented
P18-52 to P18-57 as planned. Choices: the module names reuse `settings.api.module.*`; the confirmation explanation is the Sensitive section text (not repeated); read/write boxes are grouped as fieldset/legend per module for accessibility; the admin toggle's checkbox label is the setting name itself.

## Deviations
- Strings first drafted as "Family Hub" failed the existing BrandName test; all new copy uses "FamilyHUB".
- Tasks 1 and 3 were committed together (the consent page uses the help tips and the lang/help files are shared), Task 2 separately: two commits instead of three.
- The Authorize contract fixture was used; 18-08's controller did not exist yet when the page was built (the 18-08 tests were not run here).

## Verification
- Vitest full suite: 7350 passed, 1 failed (BrandName, because of `lang/en/mail.php` from plan 18-08 containing "Family Hub"; not my file; my files verified clean, the brand test fails only on that file). Targeted run after the fix: oauth, help, brand (only the mail.php offender), i18n-phase18 all green. New/extended: `tests/js/oauth/Authorize.test.js` (25), `tests/js/auth/Login.test.js`, `tests/js/settings/PermissionsTab.test.js`, `tests/js/i18n-phase18.test.js`. Axe clean in en, sk and pl for Authorize, Error and Login hint.
- `npm run build`: OK (public/build was writable, no scratch copy needed).
- Pest `tests/Feature/Help tests/Feature/Manual`: passed (via `scripts/docker-test.sh fh1810`, empty DOCKER_CONFIG). Pint whole repo: PASS (1782 files).
- Not verified: mobile 360/390 px layout in a real browser (jsdom only; CSS uses wrap/overflow-wrap and 36 px controls), the real approve/deny flow against 18-08's controller, the live re-auth dialog.

## User documentation
Touched manual files: `resources/manual/en/admin.json`, `sk/admin.json`, `pl/admin.json` (section `permissions`, two paragraphs, same section ids and count). Help: `resources/help/topics.json`, `en.json`, `sk.json`, `pl.json`. Interim: the consent and error pages (reached only from an assistant's connect flow) are documented by the `connected-apps` topic of 18-13; no Settings entry points to them before then.

## Slovak and Polish drafts for native review
`oauth.*`, `auth.oauth_hint`, `permissions.api_access`, `permissions.api_access_admin` in `lang/sk.json` and `lang/pl.json`; the five help topics and the `oauth_consent` screen name in `resources/help/sk.json` and `pl.json`; the two new paragraphs in the manual admin topic (sk, pl). Points to check: "Zapisovať"/"Zapis" for Write, "Zamietnuť"/"Odmów" for Deny, "AI asistenti" wording.

## Known Stubs
None.

## Self-Check: PASSED
Files and commits dac7b0db, 0c3e9727 exist.
