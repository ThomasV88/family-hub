---
phase: 17-rest-api-tokens-issue-30
verified: 2026-12-04T00:00:00Z
status: human_needed
score: 5/5 roadmap success criteria verified in code (16/16 requirements); owner-only items remain
overrides_applied: 0
gaps: []
human_verification:
  - test: "Staging click-through of Settings > API access (create with re-auth for self and for another member, e-mail received, warning for unlimited health/finance, list shows holder and creator, revoke, kill switch on/sensitive_off/off, disconnect all, audit entries) at 360/820/1280 px in sk and pl"
    expected: "Everything works as the manual describes; the plaintext token is shown exactly once"
    why_human: "Visual and e-mail delivery; staging deploy only on owner request"
  - test: "Provision the Passport signing keys (oauth-private.key / oauth-public.key) as a read-only secret mount at secrets/passport on staging and production"
    expected: "deploy.sh finds the keys; token minting works; app still boots without them"
    why_human: "Server action, keys are never in the repo"
  - test: "Native review of the SK and PL drafts (UI strings, help tips api.*, manual api-access, e-mail, audit labels, API error messages)"
    expected: "Natural wording in both languages"
    why_human: "Language quality"
  - test: "Owner decision on the remaining reasoned exclusions flagged in 17-33 SUMMARY (settings.finance_accounts.*, settings.shopping.units.*, notification/push settings, profile and photo routes, holder e-mail, child profiles without sign-in, ai throttle for server-side fetches)"
    expected: "Accept as web-only or ask for capabilities"
    why_human: "Scope decision"
---

# Phase 17: REST API + tokens Verification Report

**Phase Goal:** The family admin can create a personal token and an agent or script can use it to work with every module over a REST API that can never exceed the token holder's permissions and stays in step with the app automatically.
**Verified:** 2026-12-04 against branch `main` (clean tree)
**Status:** human_needed (no code gaps found)
**Re-verification:** No, initial

## How this was checked

Code read directly (runner, token service, bootstrap, routes, nginx, parity data, migrations, audit meta allowlist, manual/help files) plus a targeted run in docker (`-p fhv17`, torn down with `down -v`):
`tests/Feature/Api/{ApiParityTest,OpenApiTest,SessionlessTest,ApiLogLeakTest,CapabilityRunnerTest,ApiNginxConfigTest}`, `tests/Feature/Api/Tokens`, `tests/Unit/Api`, `tests/Unit/Arch/ApiArchTest.php` = **160 passed (4101 assertions)**; `php artisan api:openapi --check` = "docs/api/openapi.json is up to date" (exit 0). The full suite was not run (passed in the 17-33 final gate per the summaries).

## Success criteria (roadmap contract, with owner's later decisions)

| # | Criterion | Status | Evidence |
|---|-----------|--------|----------|
| 1 | Admin only creates tokens, recent re-auth, e-mail notice, name/scopes/lifetime (30d/90d/1y/unlimited), delete grant, unlimited+sensitive warning, list with scopes/created/last used, health/finance off by default, health read/write/documents | VERIFIED | `ApiTokenService::authorize()` requires `is_admin && canSignIn()` for create/list/revoke; store route has `access:admin` + `access:recent` (`routes/web/settings-api.php`); `ApiTokenCreatedNotification` sent to the creating admin after commit; `config/api.php` lifetimes; `ApiScopes` derived from `Module`, `health:documents`, `delete`; `ApiAccessPageTest`, `ApiAccess.test.js`, Tokens tests |
| 2 | Revoke / live level drop / kill switch effective on the next call | VERIFIED | `CapabilityRunner` reads `AccessGate` every call (no JWT levels); `EnsureApiTokenActive` checks the grant; `ApiAccessMode` on/sensitive_off/off, whole-API switch in transport; revoke sets `revoked` on the Passport row and the grant; `TokenLifecycleTest`, `ApiAccessTest` |
| 3 | Bearer reads/writes all six modules; session cookie rejected; JSON + no-store | VERIFIED | `api` group has no session/cookie/CSRF; `RejectNonBearer` runs before `auth:api` (also blocks `laravel_token` cookie); `ForceJsonAccept`, `NoStoreDynamicResponses`; routes generated from the registry; `SessionlessTest` (incl. cached routes), module API tests and API-actor leak suites for wishlist, finance, health (`*ApiLeakTest`) |
| 4 | Share links and member/permission/settings/token admin not reachable; delete only with grant; per-token throttles, stricter for health/finance/AI | VERIFIED | Exclusions in `app/Api/Parity/core.php` (all with reasons); runner requires `delete` scope for destructive capabilities; limiters `api-default` 120/min, `api-sensitive` 60/min, `api-ai` 10/h + 30/day keyed by grant id (`AppServiceProvider`); `ThrottleTest` |
| 5 | Audit row before handler, fail closed, no payloads/tokens; ApiParity fails on uncovered route; OpenAPI + docs published | VERIFIED | `CapabilityRunner` step 5 writes `api_call` before `handle()` with no try/catch (`CapabilityRunnerTest` uses a failing audit logger); audit meta is an allowlist of ids (`AuditEvent::ApiCall`); `ApiParity` strict (diff: uncovered, overlap, stale, short reasons); committed `docs/api/openapi.json` in sync; manual topic `api-access` (11 sections in en/sk/pl) |

## Requirements

| Req | Status | Evidence |
|-----|--------|----------|
| CAP-01 one definition -> REST route and MCP-ready tool | SATISFIED | `routes/api.php` loops `CapabilityRegistry`; `RegistryIntegrityTest`; OpenAPI built from the same registry |
| CAP-02 handlers use only services/Query classes | SATISFIED | `ApiArchTest` (bans raw queries/Request/Inertia, with module allowlists); extractions TaskQuery/TaskActions, WishQuery, ImportFlow, LinkPreviewService, WishImageAccess |
| CAP-03 scope AND live level AND record visibility; holder = chosen member | SATISFIED | Runner steps 2-3 (primary and secondary modules); `ApiTokenHolderTest`; wishlist 404 for hidden records |
| CAP-04 ApiParity tripwire | SATISFIED | Strict, no pending state; only about 107 reasoned exclusions (about 105 core, 1 recipes `recipes.create` form page, 1 wishlist `wishlist.share` PWA entry); all module areas otherwise empty |
| TOK-01 create with name/scopes/lifetime/delete | SATISFIED | `ApiTokenService::create`, validation, `ApiTokenServiceTest` |
| TOK-02 unlimited health/finance warning | SATISFIED | UI check in `ApiAccess.test.js` (automated; visual is in the owner click-through) |
| TOK-03 list shows scopes/created/last used, immediate revoke; holder and creator | SATISFIED | `list()`, `touchLastUsed()`, `revokeRow()`; page tests |
| TOK-04 admin only, re-auth, e-mail | SATISFIED | See criterion 1; `ApiTokenNoticeTest`; EndpointMatrix rows |
| TOK-05 kill switch on/sensitive_off/off, disconnect all | SATISFIED | `ApiAccessMode`, `revokeAll()`; connected-apps wiring is explicitly phase 18 |
| TOK-06 health/finance off by default, health read/write/documents | SATISFIED | `ApiScopes`, `ApiScopesTest` |
| API-01 Bearer only, sessionless, JSON, no-store | SATISFIED | See criterion 3 |
| API-02 per-token throttles, stricter sensitive/AI | SATISFIED | See criterion 4 |
| API-03 audit before handler, fail closed, ids only | SATISFIED | See criterion 5; consent actions audited via `ConsentAudit` (`ConsentApiTest`, `HealthNoticeApiTest`) |
| API-04 capabilities for six modules incl. health documents, masked finance | SATISFIED | ~150 capability classes under `app/Api/Capabilities`; `FinanceView` masked accounts; leak suites |
| API-05 admin never exposed, delete only with grant, AI within limit | SATISFIED | Parity exclusions; runner delete rule; `api-ai` limiter |
| API-06 OpenAPI + docs | SATISFIED | `docs/api/openapi.json` check passes; manual sections `using-the-api`, `api-description`; admin download route |

REQUIREMENTS.md still shows these as "Pending"/unchecked; update the traceability table when the phase is closed.

## Owner decisions after the 17-19 checkpoint

| Decision | Status | Evidence |
|----------|--------|----------|
| No provisional exclusions; previously excluded data routes are capabilities | VERIFIED | shopping/finance/health parity files empty; plans 17-22..17-27, 17-34, 17-35 |
| Consent actions are capabilities, audited as consent events | VERIFIED | `ConsentAudit`, `ApiConsentRecorded` event, `ConsentApiTest`, `HealthNoticeApiTest`; manual section `consent-actions` |
| Auto-revoke on admin demotion | VERIFIED | `RevokeTokensOnDemotion` observer on `User` (same transaction, held and created tokens, audited); `TokenDemotionTest`; `AdminRoleWriteScanTest` |
| Tokens for other members, holder's live levels, created_by recorded | VERIFIED | `create(..., ?User $holder)`, `api_grants.created_by_id`; `ApiTokenHolderTest`; audit meta `creator` |
| `api_call` kept 1 year | VERIFIED | `AuditPrune` SQL (`event = 'api_call' ... interval '1 year'`), `AuditPruneTest` case |
| StagingDemoSeedTest determinism fix | VERIFIED (per summaries, in the full gate) | `StagingFinanceSeedDeterminismTest` exists |

## Security and hygiene checks

| Check | Status | Evidence |
|-------|--------|----------|
| No plaintext token stored/logged | VERIFIED | Passport stores only the JWT id; `api_grants` has ids only; `IssuedToken` hides the token from dump/serialise; returned once as a `private, no-store` JSON response (no session, flash or Inertia prop); no `Log::`/flash/session use in `app/Api`; queued jobs carry ids only; notification and audit meta exclude it; `ThrottleFailedApiAuth` keys on IP only; `ApiLogLeakTest`, `HealthApiLogScanTest` |
| nginx `/api/` without access log; upload body limits | VERIFIED | `docker/nginx/snippets/laravel-locations.conf` `location ^~ /api/` with `access_log off`; nested 8m/3m/12m upload locations; included by template and dev.conf; `ApiNginxConfigTest` |
| No key material in repo | VERIFIED | `git ls-files` has no PEM/key files; `git grep` for `BEGIN ... PRIVATE KEY` outside vendor finds nothing; no key file ever added in history; `.gitignore` covers `/secrets/`, `/storage/*.key`, `/storage/framework/testing/passport/`; test keys generated at runtime by `tests/Support/PassportKeys.php`; `deploy.sh` reads keys from `secrets/passport` |
| Migrations additive and safe | VERIFIED | Phase 17 adds only the five Passport tables and `api_grants` (no FK on token_id by design; others cascade/null on user) |
| Commit trailers | VERIFIED | All 90 `(17-` commits carry `Refs #30`; no `Fixes #30` anywhere in history |
| Manual and help in en/sk/pl | VERIFIED | `resources/manual/{en,sk,pl}/api-access.json` same 11 section ids; 8 `api.*` help topics in registry and in all three language files |
| Working tree | Clean | `git status` empty before and after (nothing committed by this verification except this report file) |

## Anti-patterns

No TBD/FIXME/XXX or stub patterns found in the inspected API code (runner, token service, middleware, controller). No blocker.

## Gaps

None in code. Observations (non-blocking):

1. REQUIREMENTS.md traceability still lists all 16 requirements as Pending; ROADMAP still shows Phase 17 unchecked and "19 plans" while 35 exist. Bookkeeping only.
2. The exclusion list is large (107, nearly all core/settings/auth). It is reasoned and tripwire-protected, but `settings.finance_accounts.*` and `settings.shopping.units.*` are classed as "Settings administration", which is consistent with the owner's settings exclusion but worth the owner's explicit nod (listed in human items).

## Needs the owner

- Staging click-through and e-mail delivery check.
- Provision Passport keys per stack (`secrets/passport`); never commit them.
- Native SK/PL review of everything added in 17-08..17-33.
- Accept or change the remaining exclusions listed in the 17-33 SUMMARY.
- Final `Fixes #30` belongs to the end of the milestone (phase 19), not now.

---
_Verified: 2026-12-04_
_Verifier: Claude (gsd-verifier)_
