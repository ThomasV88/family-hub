# Phase 17 Plan 32: nginx upload limits and reviewable exclusion list Summary

Nested `/api/` nginx locations now carry body limits for every API upload URL (checked statically and from the capability registry), and all 107 remaining parity exclusions have a group-specific written reason, guarded by a tripwire.

Commits: 893c0dc3 (nginx limits and tests), 07756f75 (reasons and tripwire). Both carry `Refs #30`.

## What changed
- `docker/nginx/snippets/laravel-locations.conf`: nested locations in `^~ /api/` for shopping catalog/store image (8m), recipe photos (8m), wish image (8m), finance import and preview (3m); medical 12m unchanged. Each repeats `access_log off`, security headers and fastcgi include. Health batch files reuse the medical document URL.
- `scripts/check-nginx-template.sh`: still exactly two 12m limits, nothing above 12m; new loop asserts every web upload regex has an API twin with the same limit and the API twin writes no access log.
- `tests/Feature/Api/ApiNginxConfigTest.php`: every registered POST capability with a `file` or `image` rule must match exactly one nested location with a limit >= the web limit (8/3/12) and <= 12; all nested locations have access_log off and the includes; sensitivity case (path without location matches nothing).
- `app/Api/Parity/core.php`: only the reasons changed (names untouched), 22 distinct group reasons. `recipes.php` and `wishlist.php` already had specific reasons, unchanged.
- `tests/Feature/Api/ApiParityTest.php`: module areas exclude only `recipes.create` and `wishlist.share`; core has no todo/recipes/wishlist/finance/health keys and only share-link shopping keys; every `settings.*` key is in an approved administration prefix list; reasons differ between groups.

## Verification
- `bash scripts/check-nginx-template.sh`: OK. Note: in this WSL environment `docker build` failed on the credential helper (`docker-credential-desktop.exe`), so it was run with `DOCKER_CONFIG` pointing at an empty config in the scratchpad; the nginx -t and all new assertions passed. It failed correctly once while I had a bug in the new loop (sensitivity confirmed).
- `bash scripts/check-upload-limit.sh`: OK. `bash scripts/check-compose.sh`: OK.
- Pest `ApiNginxConfigTest`: 8 passed. Pest `ApiParityTest` + `tests/Unit/Api`: 44 passed (one run showed 2 transient failures in `RegistryIntegrityTest` while plan 17-30 had half-written files in the shared tree; they were gone on the next run, not caused by this plan).
- Pint whole repo: pass. Docker project `fh1732`, `down -v` after each run.
- Not verified: no real nginx request against the new API locations (static checks only, no server access, as in 17-19). Regexes are not tested against a live nginx (regex-in-PHP vs PCRE in nginx is equivalent for these simple patterns).

## Deviations
None of substance. User documentation: no user-visible change (nginx limits and parity reasons), no `resources/manual/` file touched. Plan listed `recipes.php` and `wishlist.php` as modified; not needed (reasons already specific).

## Owner may want to review
These stay excluded as "member administration" or "settings" but are arguably borderline:
- `profile.people.show` and `profile.photo.show`: other members' profile page and photo (kept as member administration).
- `settings.notifications`, `.update`, `.gifts.update`, `.push.store`, `.push.destroy`, `.push.test`: personal settings; the push ones are per-browser Web Push registration, which cannot work through a token.
- `settings.audit`, `settings.ai_calls`: read-only admin logs.
- `recipes.create` and `wishlist.share` are non-data web entry points (empty form page, PWA share target); writes are covered by capabilities.

Everything else falls in the owner-approved categories (share links, administration of members/permissions/settings/tokens, browser entry points, login/session).

## Full exclusion list (generated from `ApiParity::excluded()`)

| Route name | Reason |
|---|---|
| settings.api_access | Token administration (create, revoke, list, access mode) is web-only: a token must never be able to mint or manage tokens |
| settings.api_access.tokens.store | Token administration (create, revoke, list, access mode) is web-only: a token must never be able to mint or manage tokens |
| settings.api_access.tokens.destroy | Token administration (create, revoke, list, access mode) is web-only: a token must never be able to mint or manage tokens |
| settings.api_access.tokens.revoke_all | Token administration (create, revoke, list, access mode) is web-only: a token must never be able to mint or manage tokens |
| settings.api_access.openapi | The OpenAPI description is a generated file offered as an administrator download in the token settings, not a data capability |
| settings.api_access.mode | Token administration (create, revoke, list, access mode) is web-only: a token must never be able to mint or manage tokens |
| home | Web shell helper (home page, session heartbeat, UI locale or style): no data of its own, meaningless without a browser session |
| heartbeat.store | Web shell helper (home page, session heartbeat, UI locale or style): no data of its own, meaningless without a browser session |
| locale.update | Web shell helper (home page, session heartbeat, UI locale or style): no data of its own, meaningless without a browser session |
| style | Web shell helper (home page, session heartbeat, UI locale or style): no data of its own, meaningless without a browser session |
| login | Interactive browser sign-in, sign-out and Google OAuth redirect: establishes the session a token replaces, never a token capability |
| login.store | Interactive browser sign-in, sign-out and Google OAuth redirect: establishes the session a token replaces, never a token capability |
| logout | Interactive browser sign-in, sign-out and Google OAuth redirect: establishes the session a token replaces, never a token capability |
| password.confirm | Password confirmation and confirm-access step-up for sensitive web pages: a browser session safeguard that tokens do not use |
| password.confirm.store | Password confirmation and confirm-access step-up for sensitive web pages: a browser session safeguard that tokens do not use |
| password.confirmation | Password confirmation and confirm-access step-up for sensitive web pages: a browser session safeguard that tokens do not use |
| settings.notifications.gifts.update | Personal notification settings (push subscriptions, channels, gift reminders): per-device browser Web Push registration and personal settings, kept as Settings (flagged for owner review) |
| auth.google.redirect | Interactive browser sign-in, sign-out and Google OAuth redirect: establishes the session a token replaces, never a token capability |
| auth.google.callback | Interactive browser sign-in, sign-out and Google OAuth redirect: establishes the session a token replaces, never a token capability |
| settings.invitations.store | Member invitation administration (create, resend, link, revoke): administrator action on who may join, never exposed through a token (owner decision) |
| settings.invitations.resend | Member invitation administration (create, resend, link, revoke): administrator action on who may join, never exposed through a token (owner decision) |
| settings.invitations.link | Member invitation administration (create, resend, link, revoke): administrator action on who may join, never exposed through a token (owner decision) |
| settings.invitations.destroy | Member invitation administration (create, resend, link, revoke): administrator action on who may join, never exposed through a token (owner decision) |
| invite.show | Public invitation acceptance page: acts before an account exists, so there is no member for a token to belong to |
| invite.accept | Public invitation acceptance page: acts before an account exists, so there is no member for a token to belong to |
| manual.index | In-app user manual page: documentation rendered for people in the web UI, no data of its own |
| settings.notifications | Personal notification settings (push subscriptions, channels, gift reminders): per-device browser Web Push registration and personal settings, kept as Settings (flagged for owner review) |
| settings.notifications.update | Personal notification settings (push subscriptions, channels, gift reminders): per-device browser Web Push registration and personal settings, kept as Settings (flagged for owner review) |
| settings.notifications.push.store | Personal notification settings (push subscriptions, channels, gift reminders): per-device browser Web Push registration and personal settings, kept as Settings (flagged for owner review) |
| settings.notifications.push.destroy | Personal notification settings (push subscriptions, channels, gift reminders): per-device browser Web Push registration and personal settings, kept as Settings (flagged for owner review) |
| settings.notifications.push.test | Personal notification settings (push subscriptions, channels, gift reminders): per-device browser Web Push registration and personal settings, kept as Settings (flagged for owner review) |
| password.request | Password reset and change flow (request, email, reset, update): credential recovery through the browser and the mailed link, not a token capability |
| password.email | Password reset and change flow (request, email, reset, update): credential recovery through the browser and the mailed link, not a token capability |
| password.reset | Password reset and change flow (request, email, reset, update): credential recovery through the browser and the mailed link, not a token capability |
| password.update | Password reset and change flow (request, email, reset, update): credential recovery through the browser and the mailed link, not a token capability |
| profile.photo.show | Own profile and member profile administration (name, photo, other members page and photo): account and member management stays in the web UI (owner decision) |
| profile.photo.store | Own profile and member profile administration (name, photo, other members page and photo): account and member management stays in the web UI (owner decision) |
| profile.photo.destroy | Own profile and member profile administration (name, photo, other members page and photo): account and member management stays in the web UI (owner decision) |
| profile.show | Own profile and member profile administration (name, photo, other members page and photo): account and member management stays in the web UI (owner decision) |
| profile.people.show | Own profile and member profile administration (name, photo, other members page and photo): account and member management stays in the web UI (owner decision) |
| profile.name.update | Own profile and member profile administration (name, photo, other members page and photo): account and member management stays in the web UI (owner decision) |
| confirm-access | Password confirmation and confirm-access step-up for sensitive web pages: a browser session safeguard that tokens do not use |
| confirm-access.store | Password confirmation and confirm-access step-up for sensitive web pages: a browser session safeguard that tokens do not use |
| confirm-access.restart | Password confirmation and confirm-access step-up for sensitive web pages: a browser session safeguard that tokens do not use |
| passkeys.options | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| passkeys.store | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| passkeys.update | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| passkeys.destroy | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.passkey.options | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.passkey.store | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| confirm-access.passkey.options | Password confirmation and confirm-access step-up for sensitive web pages: a browser session safeguard that tokens do not use |
| confirm-access.passkey.store | Password confirmation and confirm-access step-up for sensitive web pages: a browser session safeguard that tokens do not use |
| settings.members.sessions.index | Administration of other members signed-in sessions (list, sign out): security administration of browser sessions, never exposed through a token |
| settings.members.sessions.destroy | Administration of other members signed-in sessions (list, sign out): security administration of browser sessions, never exposed through a token |
| settings.members.sessions.destroy_all | Administration of other members signed-in sessions (list, sign out): security administration of browser sessions, never exposed through a token |
| settings.ai_agents | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_agents.update | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_agents.move | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_agents.bulk | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_agents.bulk.dry_run | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_agents.bulk.start | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_agents.bulk.pause | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_agents.bulk.resume | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_agents.bulk.cancel | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_calls | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.ai_calls.check | Administration of AI agents, bulk AI runs and AI call log: Settings administration (access:admin), never exposed through a token (owner decision) |
| settings.audit | Audit log page: administrator security review in the web UI, never exposed through a token (owner decision) |
| settings.members.children.store | Administration of members, permissions, children, wishlist managers and second-factor reset: member and permission administration, never exposed through a token (owner decision) |
| settings.members.children.convert | Administration of members, permissions, children, wishlist managers and second-factor reset: member and permission administration, never exposed through a token (owner decision) |
| settings.finance_accounts.index | Finance account administration (create, rename, deactivate accounts): Settings administration (access:admin), not a finance data capability |
| settings.finance_accounts.store | Finance account administration (create, rename, deactivate accounts): Settings administration (access:admin), not a finance data capability |
| settings.finance_accounts.update | Finance account administration (create, rename, deactivate accounts): Settings administration (access:admin), not a finance data capability |
| settings.health_people.members.update | Which members are linked to health people and who may see them: permission-style Settings administration, never exposed through a token |
| settings.health_people.link.update | Which members are linked to health people and who may see them: permission-style Settings administration, never exposed through a token |
| settings.help | Administration of the contextual help texts: Settings administration (access:admin), never exposed through a token |
| settings.help.show | Administration of the contextual help texts: Settings administration (access:admin), never exposed through a token |
| settings.help.update | Administration of the contextual help texts: Settings administration (access:admin), never exposed through a token |
| settings.members | Administration of members, permissions, children, wishlist managers and second-factor reset: member and permission administration, never exposed through a token (owner decision) |
| settings.members.permissions.update | Administration of members, permissions, children, wishlist managers and second-factor reset: member and permission administration, never exposed through a token (owner decision) |
| settings.security.policy | Security policy and timings (password policy, lockout, session times): Settings administration (access:admin), never exposed through a token |
| settings.security.timings | Security policy and timings (password policy, lockout, session times): Settings administration (access:admin), never exposed through a token |
| settings.members.second_factor.destroy | Administration of members, permissions, children, wishlist managers and second-factor reset: member and permission administration, never exposed through a token (owner decision) |
| settings.security | Security policy and timings (password policy, lockout, session times): Settings administration (access:admin), never exposed through a token |
| settings.security.continue | Security policy and timings (password policy, lockout, session times): Settings administration (access:admin), never exposed through a token |
| settings.shopping.units.store | Shopping units are administrator-only Settings (access:admin): Settings administration is never exposed through a token (owner decision) |
| settings.shopping.units.update | Shopping units are administrator-only Settings (access:admin): Settings administration is never exposed through a token (owner decision) |
| settings.shopping.units.destroy | Shopping units are administrator-only Settings (access:admin): Settings administration is never exposed through a token (owner decision) |
| settings.members.wishlist_managers.update | Administration of members, permissions, children, wishlist managers and second-factor reset: member and permission administration, never exposed through a token (owner decision) |
| settings.index | Settings landing and appearance pages: web UI navigation and display preferences without data of their own |
| settings.appearance | Settings landing and appearance pages: web UI navigation and display preferences without data of their own |
| shopping.share-links.store | Share links and the public shared list: never exposed through the API per owner decision |
| shopping.share-links.destroy | Share links and the public shared list: never exposed through the API per owner decision |
| shopping.shared.show | Share links and the public shared list: never exposed through the API per owner decision |
| shopping.shared.lock | Share links and the public shared list: never exposed through the API per owner decision |
| shopping.shared.items.state | Share links and the public shared list: never exposed through the API per owner decision |
| shopping.shared.finish | Share links and the public shared list: never exposed through the API per owner decision |
| two-factor.login | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.login.store | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.enable | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.confirm | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.disable | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.qr-code | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.secret-key | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.recovery-codes | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| two-factor.regenerate-recovery-codes | Second factor (TOTP, recovery codes) and passkey enrolment and challenge: browser authentication and account security, never exposed through a token |
| recipes.create | Empty create-form page of the web UI: no data of its own, recipes_create_recipe covers the write |
| wishlist.share | PWA share-target entry page of the browser (receives a shared link and opens the wish form): not a data capability; wishlist_create_wish covers the write |
