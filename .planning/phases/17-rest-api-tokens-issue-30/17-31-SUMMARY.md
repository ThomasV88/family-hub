# Phase 17 Plan 31: Settings UI for tokens for other members Summary

Settings > API access now has a member picker, the chosen member's live level next to every scope, holder and creator in the token list, en/sk/pl strings and help tips.

## Commits
- 571fe22a: controller, request, Pest tests (members with live levels, holder_id on store, holderId/createdBy rows)
- 80c32ae0: Vue (TokenForm, TokenList, ApiAccess page, UiSelect option disabled), lang, help, Vitest

## Deviations
- [Rule 3] `UiSelect.vue` (shared component, not in files_modified) gained `:disabled="option.disabled || undefined"` on options so members who cannot sign in can be listed as disabled. Backward compatible.
- Added i18n keys beyond the plan list: `member_access` ("Access of {name}: {level}"); `intro` and `create_intro` reworded (they said "modules you yourself have access to"). `settings.api.col_holder` is no longer used in the list (replaced by "For {name}" line); key left in place.
- Existing keys `your_access` and `hint.*` are kept for the self case; new `holder_*_hint` for other members. Hints for another member show only for ticked scopes (as in the plan); for the admin themselves behaviour is unchanged.

## Not verified
- No layout check at 360/390 px (app not run in a browser); wrapping uses flex-wrap/overflow-wrap only.
- `npm run build` was run in Docker (node:22) with no error shown in the output tail; I did not inspect the artefacts.

## Tests
- Pest: ApiAccessPageTest (16 pass), tokens suite + EndpointMatrix (518 pass before 1 failure in my own new test, fixed; page test re-run green), Help + Manual feature tests (65 pass with page test). Pint whole repo PASS.
- Vitest: tests/js/settings, i18n-phase17, help, ui, manual: 643 pass (includes axe en/sk/pl, with and without member picker).
- The tokens suite and EndpointMatrix were not re-run after the final test fix (only code unchanged since the green run).

## SK/PL drafts for native review
Strings in lang/{sk,pl}.json `settings.api`: intro, create_intro, holder_label, holder_self, holder_cannot_sign_in, member_access, holder_no_access_hint, holder_view_only_hint, token_for, list_for, list_created_by, list_creator_gone. Help: new `api.holder` and reworded `api.scopes` in resources/help/{sk,pl}.json.

English help `api.holder`: "Choose who the token acts as. It gets that member's own permissions, checked on every call, never yours. Health and finance still need their scopes ticked. Members who cannot sign in cannot hold a token."

## User documentation
Help tips updated here; manual topics (api-access, who-sees-what) are plan 17-33.

## Known Stubs
None.

## Self-Check: PASSED
