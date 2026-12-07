---
phase: 17-rest-api-tokens-issue-30
plan: 10
subsystem: api-tokens-docs
tags: [settings, manual, i18n]
requirements: [TOK-01, TOK-02, TOK-04, TOK-05, TOK-06]
completed: 2026-12-03
---

# Phase 17 Plan 10: Settings entry and manual Summary

Settings now lists "API access" for the administrator only, with an admin-only manual topic (8 sections) in en/sk/pl plus updates to the admin and who-sees-what topics.

## Commits
- feat(17-10): SettingsSections entry (key-round icon), KeyRound added to both Settings icon maps, test, section counts 9 -> 10
- docs(17-10): manual topic and updates

## Manual files touched (SK and PL are drafts for native review)
resources/manual/{en,sk,pl}/api-access.json (new), admin.json (API access in `where`, audit sentence), who-sees-what.json (new section `api-tokens`).
No help-tip change (the seven tips came with 17-08).

## Verification
- Vitest manual, help, i18n-phase17, settings: 522 passed (29 files).
- Pest Settings, Manual, Audit, AccountAdmin, Help: 199 passed. Pint clean (1420 files).
- Containers `fh1710` removed.

## Deviations
- [Rule 3] Adding the section changed the admin `sections` prop count from 9 to 10, so six existing tests were updated (AuditPageTest, MembersPageTest, AiCallsPageTest, AiAgentsPageTest, AccountAdminTest, HelpAdminTest).
- [Rule 3] `key-round` was not in the icon maps of SettingsLayout.vue and Settings/Index.vue; added KeyRound to both.
- Not verified: the page and nav icon were not rendered in a browser; the e-mail notice on token creation is described from the plan (not checked against the notification code).
