---
phase: 17-rest-api-tokens-issue-30
plan: 08
subsystem: api-tokens-settings-ui
tags: [settings, api-tokens, vue, help-tips, i18n]
requires: [17-05, 17-06]
provides: [settings.api_access routes, ApiAccess page, passport-purge schedule]
key-files:
  created:
    - app/Http/Controllers/Settings/ApiAccessController.php
    - app/Http/Requests/Settings/StoreApiTokenRequest.php
    - routes/web/settings-api.php
    - tests/Support/EndpointMatrix/settings-api.php
    - tests/Feature/Settings/ApiAccessPageTest.php
    - resources/js/Settings/ApiAccess/{TokenForm.vue,TokenList.vue,scopes.js}
    - tests/js/settings/ApiAccess.test.js
    - tests/js/i18n-phase17.test.js
  modified:
    - resources/js/Pages/Settings/ApiAccess.vue
    - app/Api/Parity/core.php
    - routes/console.php
    - lang/{en,sk,pl}.json
    - resources/help/{topics,en,sk,pl}.json
completed: 2026-12-03
---

# Phase 17 Plan 08: Settings > API access Summary

Family-admin token administration: create (name, scopes per module, lifetime, delete permission, one-time token as no-store JSON), family-wide list, revoke one or all, kill switch, daily `passport:purge`, and seven help tips in en/sk/pl.

## Commits
- fc28d3a: controller, request, routes, parity exclusions, matrix rows, purge schedule, placeholder page, Pest tests
- bbcca35c: Vue page, TokenForm, TokenList, scopes.js, strings, help tips, Vitest tests

## Planner decisions implemented
- P-07: `access:recent` on create and on mode change only; revoke and revoke-all are instant.
- P-08: store answers 201 JSON `{grant, token}` with `Cache-Control: private, no-store`; no session, flash or Inertia prop carries the token (test greps the `sessions` table with the database driver). The controller's only `->with(` calls are toast keys on the 303 routes.
- P-06: list is family-wide (holder name shown), revoked rows stay 30 days (ApiTokenService::list).
- destroy, revoke-all and mode answer JSON for JSON callers (the Vue page uses securityFetch) and 303 + toast key for plain requests (the matrix rows).
- The one-time dialog is not dismissable (Esc or scrim click would lose the token); only "I have saved it" closes it and drops the token from component state.
- Own level shown per module with "no access" and "view only" hints; boxes stay selectable.
- Settings section entry (`api_access` in SettingsSections) NOT added: that ships in 17-10 with the manual topic. Manual: 17-10.

## Verification
- Pest: ApiAccessPageTest + EndpointMatrixTest + ApiParityTest: 299 passed. Manual, Settings and Help feature folders: 135 passed.
- Vitest: ApiAccess.test.js (incl. axe in en/sk/pl and the form alone), i18n-phase17, help/HelpCoverage, manual/: 98 passed. Earlier run of tests/js/help in full also passed. `npm run build` succeeds.
- Pint: my files clean. `pint --test` still fails on 17-07's untracked files (tests/Feature/Api/SessionlessTest.php, ApiLogLeakTest.php, ThrottleTest.php); not touched by me.

## Deviations
- [Rule 3] Strings: the service error keys `api.tokens.error.*` already existed in lang (17-05); toast keys use `settings.api.toast.*`. The controller passes `params` (count) for the revoke-all toast, so it reads "All tokens revoked: N" (no plural form).
- [Rule 3] UiAlert gives role="status" for non-danger variants, so the unlimited warning is wrapped in a `div role="alert"`.
- Not added: `settings.api_access.tokens.store` / `.mode` to `SensitiveRoutes::accessGranting()` (tests/Support, outside this plan's files); both routes carry access:recent anyway and the existing tests pass. Worth adding in a later plan if the owner wants them in that list.
- Task 2 and 3 landed in one commit because the help-coverage test requires tips and registry together.

## Not verified
- The page was not rendered in a browser; 360/390 px layout is unverified (only jsdom axe checks and wrapping-friendly CSS: flex-wrap, overflow-wrap on tokens, scope chips and names).
- Colour contrast is covered by the repo's token test, not axe here.

## Native review needed
- All SK and PL strings in `lang/sk.json`, `lang/pl.json` (`settings.api.*`, `settings.section.api_access`) and the seven `api.*` help texts in `resources/help/sk.json`, `pl.json` are drafts for native review.

## Threat flags
None beyond the plan's register (T-17-35..40 mitigated as specified: access:admin on all 5 routes with literal matrix rows for 7 roles, access:recent, session grep test, unticked sensitive scopes plus warning).

## Self-Check: PASSED
Files and both commits exist (fc28d3a, bbcca35c).
