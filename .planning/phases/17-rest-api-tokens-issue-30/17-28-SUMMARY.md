---
phase: 17-rest-api-tokens-issue-30
plan: 28
subsystem: api-tokens
tags: [tokens, holder, demotion, audit]
requires: [17-05, 17-07, 17-20]
provides: [tokens for other members, automatic revocation on admin demotion]
affects: [17-30, 17-31, 17-33]
key-files:
  created: [app/Api/Tokens/RevokeTokensOnDemotion.php, tests/Feature/Api/Tokens/ApiTokenHolderTest.php, tests/Feature/Api/Tokens/TokenDemotionTest.php, tests/Unit/Arch/AdminRoleWriteScanTest.php]
  modified: [app/Api/Tokens/ApiTokenService.php, app/Notifications/ApiTokenCreatedNotification.php, app/Models/User.php, lang/{en,sk,pl}.json, lang/{en,sk,pl}/mail.php, tests/Feature/Api/Tokens/ApiTokenNoticeTest.php]
commits: [06f7a87f, cd39d158]
completed: 2026-12-04
---

# Phase 17 Plan 28: Tokens for other members and demotion revocation

`ApiTokenService::create()` takes an optional holder (a member who can sign in); the token acts with the holder's live levels. A User observer revokes every token an admin holds or created when the admin loses the admin role.

## What changed
- `create(..., ?User $holder = null)`: default holder is the admin (backward compatible). A holder who cannot sign in gives a ValidationException on `holder` (`api.tokens.error.holder`). Audit `api_token_created`: actor = creating admin, target = holder, meta.holder = holder. Mail goes to the creating admin only, with a line naming the holder (none for a self token); the holder is not mailed.
- `revoke()` audit now has the holder as target; any admin may revoke any token.
- `revokeRow()` accepts a null actor. New `revokeConnectedTo($admin, ?$actor)` (locks, revokes held and created, one `api_tokens_revoked_on_demotion` row with count and created; no authorisation, called only by the observer).
- `RevokeTokensOnDemotion` observer registered with `#[ObservedBy]` on User; runs in the same transaction (no afterCommit); actor = signed-in user or null in the console.
- `AdminRoleWriteScanTest` arch scan (non-vacuous).
- Holder semantics need no change in the transport: Passport user = holder, EnsureApiTokenActive checks grant.user_id and canSignIn() at call time, runner uses the holder's live levels (tests: child holder 200 on todo / 403 on finance, no-grant holder 403 but /me 200, creator without grants works for a Parent holder, lowering a level narrows the next call, api_call actor = holder and meta.creator = admin, losing sign-in gives 401).
- No migration: `api_grants.user_id` is the owner's "holder_id", `created_by_id` is the creator (existing since 17-05).

## Paths that can change is_admin today
`CreateAdmin` command (sets true on creation), `StagingSeeder` (forceFill true). `CreateChild` and `InviteService` set false on creation. NO web UI path changes `is_admin` today (MembersController only reads it), so demotion revocation is observer-only and cannot be click-tested in the app; a future Members UI demotion is covered automatically (also covered: any Eloquent save; the arch scan blocks query-builder writes).

## Tests
- Targeted: tests/Feature/Api/Tokens + AdminRoleWriteScanTest: 50 passed.
- Wider run (Tokens, TokenLifecycleTest, ApiAuditMetaTest, Settings, Unit/Arch, StagingSeedTest): 229 passed, 1 failed (my own test bug, an erroneous sed, fixed and re-run green; the broader suite was not re-run in full afterwards, only the Tokens + arch scan subset).
- Pint whole repo in Docker: PASS (1705 files).

## Deviations
- [Rule 3] The whole-repo Pint run auto-fixed style in other plans' in-flight files (app/Api/Capabilities/Wishlist/Images/UploadWishImage.php, tests/Feature/Api/Modules/WishlistMediaApiTest.php). I did not stage or commit them; they belong to 17-35.
- Test fixture: a child profile without sign-in needs `password_set=false` because of the DB check constraint `users_child_no_credentials`.
- ApiTokenServiceTest.php was not modified (plan listed it); the new behaviour is covered in ApiTokenHolderTest/NoticeTest and existing assertions still pass.

## User-visible text changed ahead of the manual
The mail line `api_token_created_holder` and the error `api.tokens.error.holder` (en/sk/pl) changed before the Settings UI (17-31) and manual/help (17-33); nothing is pushed or deployed between plans. sk/pl are drafts for native review. No manual/help files touched here (17-33).

## Open questions for the owner
1. Should the holder also get an e-mail when a token is created for them (currently creator only, T-17-117 accepted)?
2. Child profiles without sign-in (no e-mail, sign_in_disabled) cannot hold a working token (the middleware refuses them and the same flag marks admin-disabled accounts); creation for them is refused. Allow a separate "API only" flag later?

## Not verified
Not click-tested (no UI path). Full-repo Pest suite not run; parity/matrix suites not run here (other plans' routes in flight).

## Self-Check: PASSED
Files and commits 06f7a87f, cd39d158 exist.
