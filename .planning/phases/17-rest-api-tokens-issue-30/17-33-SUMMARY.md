---
phase: 17-rest-api-tokens-issue-30
plan: 33
subsystem: api
tags: [manual, openapi, gate, i18n]
requires: [17-20, 17-21, 17-22, 17-23, 17-24, 17-25, 17-26, 17-27, 17-28, 17-29, 17-30, 17-31, 17-32, 17-34, 17-35]
provides: ["manual (en, sk, pl) for tokens for other members, consent actions, API audit retention, API files and e-mail budget", "OpenAPI description in sync", "green full local gate"]
key-files:
  modified:
    - resources/manual/en/api-access.json
    - resources/manual/sk/api-access.json
    - resources/manual/pl/api-access.json
    - resources/manual/en/who-sees-what.json
    - resources/manual/sk/who-sees-what.json
    - resources/manual/pl/who-sees-what.json
    - resources/manual/en/admin.json
    - resources/manual/sk/admin.json
    - resources/manual/pl/admin.json
    - tests/Feature/Api/OpenApiTest.php
    - tests/Feature/Finance/ImportPreviewTest.php
    - tests/Feature/Recipes/PruneRecipeImagesTest.php
    - tests/Support/ApiActor.php
    - tests/Feature/Api/Tokens/ApiTokenHolderTest.php
metrics:
  completed: 2026-12-04
---

# Phase 17 Plan 33: Manual and full gate Summary

The manual now describes everything 17-20..17-35 changed (all three languages, same section ids and counts, new section `consent-actions`), `docs/api/openapi.json` is in sync, and the whole local gate is green: Pest 4967 passed / 1 skipped, Vitest 7300 passed, build with SW-PRECACHE OK, cached routes OK, Pint, nginx/compose/secrets/upload-limit checks OK. Full parity and the full EndpointMatrix are part of that Pest run.

Commits (all `Refs #30`): 5d921d02 (manual), 55e96023 (OpenApiTest assertion), 5af073ee (two web nginx tests), f97064fe (test clock wait).

## Manual (touched files)
`resources/manual/{en,sk,pl}/api-access.json`, `resources/manual/{en,sk,pl}/who-sees-what.json`, `resources/manual/{en,sk,pl}/admin.json`. SK and PL are drafts for native review.
- api-access: `what` (token acts as one member), `create` (new step **Token for**, notice names the member; members who cannot sign in cannot hold a token), `scopes` (level shown is the chosen member's), `list-revoke` (**For** / **Created by**, any admin can revoke, automatic revocation when an admin loses the role: held and created tokens), `audit` (creator named, API calls kept 1 year, others 2), NEW `consent-actions` with the prompt-injection warning (T-17-134/T-17-122), `using-the-api` (files and uploads, CSV import, upload batches, the e-mail budget shared between app and API, link preview and wish picture fetch count against the strict AI limit, share links and administration stay app-only).
- who-sees-what `api-tokens`: a token acts as the member it was created for.
- admin: "Entries are kept for 2 years, API calls for 1 year."
- Tests: ManualCoverage + HelpCoverage 153 passed (8 files), `tests/Feature/Manual` 10 passed. Help tips were done in 17-31, no change needed here.

## Deviations from Plan

**1. [Rule 1 - Bug] `OpenApiTest` expected the word "web-only" in the exclusion reason.** 17-32 reworded `settings.api_access.openapi` to "The OpenAPI description is a generated file offered as an administrator download in the token settings, not a data capability". The reason is right (the download is not token administration), so the assertion now expects 'not a data capability' and keeps its intent (excluded with a reason, not an API route). Commit 55e96023.

**2. [Rule 1 - Bug] Two older web tests broke because of 17-32's nested `/api/` nginx locations.** `ImportPreviewTest` ("3m body limit") and `PruneRecipeImagesTest` ("exactly one recipe photo location") counted occurrences in the shared snippet and now saw the web location plus its API twin. The tests count 2 (web + `/api/v1`) and `ImportPreviewTest` additionally asserts the API twin exists. Not caught earlier because 17-32 ran only its own tests. Commit 5af073ee.

**3. [Rule 1 - Bug, test harness] Intermittent spurious 401 in API tests: root cause found (environment clock), mitigated in the test harness.** See below. Commit f97064fe.

No Rule 4 items. No RuleMapper change was needed (OpenAPI generated without unknown rules).

## Flaky tests: findings (requirement 2)
Seen in this plan: the first full Pest run had 3 failures (the two nginx tests above, plus `ApiTokenHolderTest` "api_call rows name the holder..." with 401). I then ran `tests/Feature/Api` and `tests/Feature/Api/Modules` repeatedly: a random single test failed in roughly one of three runs (`ApiMatrixTest`, `HealthApiLeakTest`, `HealthRecordsApiTest`, `WishlistApiLeakTest` x2, `WishlistMediaApiTest`), always a spurious 401 on the first call with a freshly minted token, never reproducible in isolation (ApiTokenHolderTest 25 of 25 passes alone). Not a leak: with temporary logging in the exception renderer (removed again, `bootstrap/app.php` is unchanged) the 401 was a Passport `AuthenticationException` for a valid, non-revoked token row, and the JWT `iat/nbf` was ~0.64 s later than `microtime(true)` at the moment of the refusal. Cause: in this Docker/WSL2 environment PHP's `DateTimeImmutable('now')` and `microtime(true)` disagree (measured by a 60 s loop on an idle container: 3 samples off by up to 3.99 s), so the clock the token is stamped with can be ahead of the one the validator reads a few milliseconds later and the token is "not yet valid". Production tokens are used long after issue, so this does not affect real use, and no state is shared between tests (guards/scoped instances/cache are reset by the helpers).
Mitigation: `ApiActor::settle()` (used by `ApiActor::token()` and by `holderBearer` in `ApiTokenHolderTest`) waits, bounded to 6 s, until the clock has passed the token's `nbf`. After it, the full Pest run was green (4967 passed) (see "Not verified"). Other test files that read `->plainText` directly (TokenLifecycleTest, ApiAuditMetaTest, TokenDemotionTest, ApiTokenNoticeTest, ApiTokenServiceTest) were not given the wait; they may in theory still flake in this environment.

## Gate results
| Check | Result |
|---|---|
| `php artisan api:openapi` / `--check` | regenerated: file already identical, up to date (124 paths, 175 operations) |
| Whole Pest (serial, 2048M) | final run: 4967 passed, 1 skipped, 54321 assertions, 1119 s. First run (before fixes): 3 failed, 4964 passed |
| Failures re-run in isolation | `ImportPreviewTest`, `PruneRecipeImagesTest`, `ApiTokenHolderTest`, `OpenApiTest`: 35 passed; ApiTokenHolderTest 25/25 alone |
| Vitest whole | 219 files, 7300 tests passed |
| `npm run build` | OK, SW-PRECACHE OK (built in place; `public/build` is git-ignored and user-owned here, no scratch copy needed) |
| `scripts/verify-api-cached.sh` | VERIFY-API-CACHED OK |
| Pint `--test` | pass (1714 files) |
| check-nginx-template, check-compose, check-secrets, check-upload-limit | all OK (DOCKER_CONFIG set to an empty dir for the credential helper) |
| Docker | project `fh1733`, `down -v` after each run |

Operations per module (OpenAPI): meta 1, todo 8, shopping 26, recipes 24, wishlist 33, finance 27, health 56 (175 in total). Parity exclusions: 107 in `app/Api/Parity/core.php` (22 distinct reasons) plus `recipes.create` and `wishlist.share`; the full row list is in 17-32-SUMMARY.md and is generated by `ApiParity::excluded()`.

## Exclusions by group (reasons from 17-32)
| Group | Examples | Reason |
|---|---|---|
| Token administration | settings.api_access.* (store, destroy, revoke_all, mode) | a token must never mint or manage tokens |
| OpenAPI download | settings.api_access.openapi | generated file download, not a data capability |
| Web shell | home, heartbeat.store, locale.update, style, settings.index, settings.appearance, manual.index | no data of their own, meaningless without a browser session |
| Sign-in, password, 2FA, passkeys, confirm-access | login*, logout, password.*, two-factor.*, passkeys.*, confirm-access*, auth.google.* | establishes or protects the browser session a token replaces |
| Member administration | settings.members.*, invitations, children, wishlist managers, health_people links, invite.* | never exposed through a token (owner decision) |
| Sessions of members | settings.members.sessions.* | security administration of browser sessions |
| AI administration and logs | settings.ai_agents.*, settings.ai_calls* | Settings administration (owner decision) |
| Settings | settings.security*, settings.help*, settings.finance_accounts.*, settings.shopping.units.* | Settings administration (access:admin) |
| Audit page | settings.audit | administrator security review in the web UI |
| Share links | shopping.share-links.*, shopping.shared.* | never through the API (owner decision) |
| Profile | profile.show/name/photo.*, profile.people.show | account and member management stays in the web UI |
| Notifications | settings.notifications* (incl. push.*) | personal settings, per-browser Web Push |
| Entry points | recipes.create, wishlist.share | empty form page, PWA share target; writes covered by capabilities |

## Owner may want to review (from 17-32)
Borderline exclusions, kept out of the API for now:
- `profile.people.show` and `profile.photo.show`: another member's profile page and photo.
- `settings.notifications`, `.update`, `.gifts.update`, `.push.store`, `.push.destroy`, `.push.test`: personal settings; the push ones are per-browser registration and cannot work through a token.
- `settings.audit`, `settings.ai_calls`: read-only admin logs.
- `recipes.create`, `wishlist.share`: non-data web entry points.

## Open questions for the owner
1. Should the holder also get an e-mail when a token is created for them? Today only the creator gets it, with the holder's name (T-17-117 accepted).
2. Child profiles without sign-in (no e-mail, `sign_in_disabled`) cannot hold a working token: creation is refused and the middleware would refuse them anyway. Allow a separate "API only" flag later?
3. `ai` throttle (10/hour, 30/day per token) is applied to server-side fetches `wishlist_fetch_wish_image` and `wishlist_start_link_preview`, and to rescan/continue of Health batches: keep, or use a separate limit for fetches (17-35)?
4. The borderline exclusions above (profile.people.show, profile.photo.show, settings.notifications.*, settings.audit, settings.ai_calls).
5. Prompt-injection residual risk of the consent actions (recipe import notice, Health AI consent and notices) was accepted by the owner on 2026-12-04; the manual now warns administrators. Revisit only if more consent-type capabilities appear.
6. Admin demotion revocation is observer-only: no web UI path changes the admin role today, so it is covered by tests and the observer, not by a click path.
7. Retention: `api_call` audit rows are kept 1 year, other rows 2 years (documented in the manual).
8. The API and the web share one hourly and daily list-e-mail budget (documented).

## Owner items still open
- Staging click-through (nothing was deployed): create a token for another member, check holder/creator in the list, a consent action, uploads (picture, recipe photo, wish picture, CSV import, Health batch) through a real nginx, e-mailing a list through the API.
- Native review of all SK and PL strings from 17-20..17-35: `lang/{sk,pl}.json` (`settings.api.*`, mail and error lines), `resources/help/{sk,pl}.json` (`api.holder`, `api.scopes`), and the manual drafts listed above (api-access, who-sees-what, admin).

## Not verified
- No real nginx request against the new `/api/v1` upload locations (static checks and `nginx -t` only), no server, no staging.
- The clock mitigation lowers but was not proven to remove the environment flakiness: after the fix the full Pest run was green once; I did not repeat the directory loops after it. Test files that read `->plainText` directly were not given the wait.
- Known pre-existing skipped test: 1.
- Native-language quality of SK/PL text.

## Self-Check: PASSED
Commits 5d921d02, 55e96023, 5af073ee, f97064fe exist; the nine manual files and `docs/api/openapi.json` (unchanged, in sync) are in place.
