# Phase 17: REST API + tokens (issue #30) - Research

**Researched:** 2026-12-03
**Domain:** Laravel 13 capability layer, Passport 13 personal access tokens, sessionless REST, parity tests
**Confidence:** MEDIUM-HIGH (repo facts read from code; Passport behaviour read from 13.x source and docs, not yet run here. The Passport spike remains step 1.)

<user_constraints>
## User Constraints (from CONTEXT.md)

### Locked Decisions
- Hosted inside the existing Laravel app under `/api`, same domain, no new container.
- Capability registry (`app/Api/*`): one definition (name, scope, input rules, handler, covers(), annotations) generates REST routes now and MCP tools in phase 18. A single `CapabilityRunner` does: scope check, live `AccessGate` level, validation, audit row written BEFORE the handler (fail-closed), then the handler. Handlers call only services/Query classes taking the `User`; an arch test bans raw `Model::query()`, Request and Inertia inside capabilities. Todo and Wishlist inline queries must be extracted into Query classes first.
- Effective right = token scope AND `api_grants` (not revoked) AND live per-module level AND record-level visibility. Tokens carry scopes only, never levels. Read permissions live from the DB, never from JWT claims.
- Tokens: Laravel Passport ^13 (JWT, DB revocation check per request, `Passport::ignoreRoutes()` with our own named, access-ruled routes if feasible), personal access tokens in this phase. Override the 1-year default TTLs. Keys in env/secret mount (repo is public). One new table `api_grants` (consent/scope ledger and kill-switch state as needed). Hash anything stored.
- Scopes: `<module>:read|write` per module (todo, shopping, recipes, wishlist, finance, health); health additionally `health:documents`; deletion is a separate per-token `delete` grant. Health and finance scopes are OFF by default and granted explicitly. Scope vocabulary is derived from `Module` and never renamed once published.
- Token lifetime chosen by the creator per token: 30 days, 90 days, 1 year or unlimited; the UI warns when a token with health or finance scope is unlimited. Only parents and admin can create tokens (child accounts cannot). A family-admin kill switch disables all API access or only sensitive (health, finance) access, plus a "disconnect all" action (fully wired to connected apps in phase 18).
- Health: everything is allowed for a token that holds the scopes (read, write, original documents) per the owner. Default visibility: own records plus subjects the user may view in the UI, audited by subject id.
- Never exposed: share-link creation/revocation; member, permission, settings and token administration (recorded in `ApiParity::excluded()` with reasons). Deletion only for tokens with the delete grant. AI extraction runs are allowed but rate-limited per token.
- Sessionless `api` middleware group modelled on `shared-link` in `bootstrap/app.php`: no session, cookie, CSRF or Inertia; Bearer only (session cookie rejected), force JSON errors, `no-store`, throttle by token id (stricter for health/finance and AI runs), locale from user. A fail-closed `EnsureCapabilityBound` replaces web-only `EnsureRouteDeclaresAccess` for these routes.
- Audit: reuse the existing audit log with new events and meta keys (`via`, `token`, `client`, `capability`); store ids only, never payloads or tokens; redact Authorization everywhere (nginx and Laravel logs); no body logging on health/finance routes.
- Data minimisation: masked finance accounts (no IBAN), no share-link secrets, wishlist reservations hidden from the recipient exactly as in the UI (404 for hidden records), allowlisted Resources never `toArray()`.
- Tests: `ApiParity` tripwire, registry integrity, `ApiMatrix` (7 roles x scopes), existing Medical/Finance/Wishlist leak suites re-run as an API actor, `ApiArchTest`, sessionless test (no `sessions` row, no Set-Cookie), role x scope x module contract matrix. Run the OAuth/API suite also with cached routes and config.
- Build order: (1) Passport install spike; (2) capability skeleton + ApiParity with the FULL initial exclusion list (red tests first); (3) auth core (Passport, api_grants, middleware, audit, throttles, one end-to-end read capability `todo.tasks.list`); (4) modules by rising sensitivity: To-do, Shopping, Recipes, Wishlist, Finance, Health; (5) Settings > API access UI, `passport:purge` in the scheduler, manual + help tips in en/sk/pl, OpenAPI export.
- Project rules apply: user documentation rule (manual + contextual help in en/sk/pl), GSD, issue tracking (`Refs #30`), tests in docker with unique compose project names and `down -v`, endpoint-matrix rows for every named route, Pint.

### Claude's Discretion
Exact capability naming (`module_verb_object`), pagination format, OpenAPI generation method, token-list UI layout, access-token TTL value (about 1 h prod, short on staging).

### Deferred Ideas (OUT OF SCOPE)
OAuth server, consent page, `/mcp`, connected apps list (phase 18); real-phone acceptance, red team, production rollout, data-protection note (phase 19); MCP Apps/UI, prompts/resources, CIMD, per-person health token restriction, field-level health scopes.
</user_constraints>

<phase_requirements>
## Phase Requirements

| ID | Description | Research Support |
|----|-------------|------------------|
| CAP-01..04 | Registry, runner, parity, arch bans | Sections "Capability layer", "ApiParity", "Extraction list" |
| TOK-01..06 | PAT create/list/revoke, lifetimes, kill switch, purge | Sections "Passport 13 facts", "Token model", "Kill switch" |
| API-01..06 | Sessionless Bearer REST, throttles, audit, minimisation, OpenAPI | Sections "Middleware group", "Audit", "OpenAPI" |
</phase_requirements>

## Summary

Passport 13.12 (released 2026-11-12, PHP ^8.2) fits as planned. Personal access tokens are minted by `$user->createToken($name, $scopes)`, which internally runs the OAuth server's `personal_access` grant and returns a JWT. Revocation is checked in the DB on every request, and scopes live in the JWT and in `oauth_access_tokens.scopes`. Per-token lifetime is possible, but not through an official parameter: the grant TTL is read from the static `Passport::personalAccessTokensExpireIn()` each time `createToken` resolves the (non-singleton) `PersonalAccessTokenFactory`. Set it immediately before each `createToken` call and verify in the spike.

The repo already has the right seams. `AccessGate` is a request-scoped per-user level lookup (no admin shortcut), `RequireAccess` is the web-only rule guard (it uses the session-based `SensitiveGate` for health/finance), the audit log is an allowlisted-meta append-only table, and `EndpointMatrix` is a name-keyed array of literals that can be reused as the parity source. Finance and Health already sit behind Query classes. Todo (14 inline query sites in controllers) and Wishlist (21 sites, plus `ListPage`/`GiverListPage` that take `Request` and return Inertia) need extraction first, and Wishlist's existing arch tests constrain how capabilities may be split (owner side must never touch reservation classes).

**Primary recommendation:** Build `app/Api/` as a closure-free registry (controller class + route defaults, so `route:cache` works), run all capabilities through one `CapabilityRunner`, bind `auth:api` with Passport's `TokenGuard` in a new sessionless `api` group, mint tokens only via one `ApiTokenService` that sets the TTL, writes `api_grants`, and audits. Use a tiny in-house OpenAPI exporter (no package).

## Architectural Responsibility Map

| Capability | Primary Tier | Secondary Tier | Rationale |
|------------|-------------|----------------|-----------|
| Token minting, scopes, revocation | API / Backend (`ApiTokenService`, Passport) | Database (`oauth_access_tokens`, `api_grants`) | Server-side only; JWT is only a bearer of scopes |
| Permission decision | API / Backend (`CapabilityRunner` + `AccessGate`) | Database (`module_permissions`) | Read live per request, never from claims |
| Record visibility | Backend Query/Service classes | Database | Same classes as the web UI, so rules cannot diverge |
| Kill switch, sensitive opt-in | Backend (`AppSettings`, middleware) | Settings UI (Vue) | Enforced per request in middleware |
| Token settings UI | Frontend (Inertia/Vue page) | Backend controller (web, session) | Token admin is web-only, never in `/api` |
| OpenAPI doc | Backend (artisan export + snapshot) | CDN/static not needed | Generated from registry, committed |

## Standard Stack

### Core
| Library | Version | Purpose | Why Standard |
|---------|---------|---------|--------------|
| laravel/passport | ^13.12 (latest 13.12.0, published 2026-11-12) [VERIFIED: packagist p2 API] | PAT issuing, JWT validation, revocation, purge | Owner-locked; official Laravel OAuth package |

No other new runtime package. `laravel/mcp` belongs to phase 18. Passport pulls in `league/oauth2-server`, `lcobucci/jwt`, `nyholm/psr7`, `symfony/psr-http-message-bridge` (transitive; not checked individually in this session). `composer.json` currently has no passport and none in `vendor/laravel/` [VERIFIED: ls vendor/laravel].

### Package Legitimacy Audit

| Package | Registry | Age | Downloads | Source Repo | slopcheck | Disposition |
|---------|----------|-----|-----------|-------------|-----------|-------------|
| laravel/passport | Packagist | 10+ yrs, first-party Laravel | very high | github.com/laravel/passport | not run (PyPI tool, not applicable to Composer; package is first-party, versions confirmed via packagist p2 API and raw GitHub 13.x source) | Approved per owner memory (no approval prompts); owner already locked it in CONTEXT |

**Packages removed:** none. **Packages flagged:** none. Package name is named in the official Laravel docs [CITED: laravel.com/docs/13.x/passport].

**Installation (spike, in docker):**
```bash
docker compose run --rm app composer require laravel/passport:^13.12
docker compose run --rm app php artisan vendor:publish --tag=passport-migrations   # NOT install:api (see pitfalls)
```

### Alternatives Considered
| Instead of | Could Use | Tradeoff |
|------------|-----------|----------|
| Passport PAT | Sanctum | Locked out: phase 18 needs OAuth; one token system for both |
| Hand-written OpenAPI exporter | dedoc/scramble, l5-swagger | Reflection/annotation heavy, second source of truth; registry already has everything |

## Passport 13 facts (grounded in 13.x source and docs)

| Topic | Finding | Source |
|-------|---------|--------|
| Install | Docs: `php artisan install:api --passport` publishes and runs migrations, creates keys, and offers to create the personal access client. `passport:install` is the older name. [CITED: laravel.com/docs/13.x/passport] | docs |
| Why not blindly run install:api | It prompts and also scaffolds `routes/api.php` and may touch `bootstrap/app.php` and `config/auth.php`. Do the steps by hand in the spike so nothing unexpected lands in the repo: composer require, publish migrations, `passport:keys`, add `api` guard, `passport:client --personal`. | ASSUMED (install:api behaviour from general Laravel knowledge; confirm in spike) |
| User model | Needs `use Laravel\Passport\HasApiTokens;` and `implements Laravel\Passport\Contracts\OAuthenticatable`. `HasApiTokens::createToken($name, $scopes)` delegates to `PersonalAccessTokenFactory::make()`. | [VERIFIED: 13.x src/HasApiTokens.php] |
| Guard | `config/auth.php` `'api' => ['driver' => 'passport', 'provider' => 'users']`. | docs, [CITED] |
| Migrations | `oauth_access_tokens`: `char(80) id` PK, `foreignId user_id` (bigint, matches `users.id`), `foreignUuid client_id`, `name`, `text scopes`, `boolean revoked`, `expires_at`. Plus auth_codes, refresh_tokens, clients, device_codes. New tables get fh_app grants through the existing `ALTER DEFAULT PRIVILEGES` in `docker/postgres/init/01-roles.sh`, so no GRANT is needed. | [VERIFIED: raw 13.x migration, repo init script] |
| Keys | Docs: keys are generated by `passport:keys` and normally not committed; load from a path with `Passport::loadKeysFrom($dir)` or from env after `vendor:publish --tag=passport-config` (`PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY`). Default storage path is not stated in the docs page. | [CITED: laravel.com/docs/13.x/passport] |
| Keys in this repo | Multi-line PEM in `app.env` is fragile (compose env_file). Recommend a read-only mounted secret directory per stack (`secrets/passport/`, mounted into `app` only, ai-worker never) plus `Passport::loadKeysFrom(config('api.keys_path'))` with the path in a new `config/api.php` (never `env()` in the provider: `config:cache` makes `env()` null). Add `/storage/*.key` and `secrets/` to `.gitignore` if missing. Key files must be readable only by the php-fpm user. Staging and production get different key pairs (a token from one must not validate on the other). | ASSUMED (design), mounting pattern read from `compose.server.yaml` |
| Personal access client | Required: `php artisan passport:client --personal`. `getPersonalAccessClientEntity($provider)` looks up the client by provider; without it `createToken` fails. Make this idempotent in deploy (a small artisan command `api:ensure-client` run after migrate), not a manual step. | [VERIFIED: 13.x ClientRepository, ClientCommand options] |
| Scopes | `Passport::tokensCan([...])` in `boot`. `finalizeScopes` for `personal_access` keeps `*` allowed and silently FILTERS scopes not registered via `tokensCan`. So a typo drops a scope without error: assert after minting that stored scopes equal the requested ones. Never mint `*`. | [VERIFIED: 13.x Bridge/ScopeRepository.php] |
| Derive scopes | `tokensCan` array built from `Module::cases()` (`<m>:read`, `<m>:write`) + `health:documents` + `delete`. Registry integrity test asserts every capability scope is in this list. | CONTEXT decision |
| Per-token expiry | `PersonalAccessTokenFactory` is bound with a contextual `give()` closure that builds a fresh AuthorizationServer with `enableGrantType(new PersonalAccessGrant, Passport::personalAccessTokensExpireIn())` and is not a singleton. `createToken` calls `app(PersonalAccessTokenFactory::class)` each time. So: `Passport::personalAccessTokensExpireIn(CarbonInterval::days(90)); $user->createToken(...)` yields a 90-day JWT `exp` and `oauth_access_tokens.expires_at`. Setting the static is process-global: always set it in `try/finally` right before the call and reset afterwards. | [VERIFIED by source reading: 13.x PassportServiceProvider, Passport.php]; runtime behaviour to confirm in spike |
| "Unlimited" | JWT `exp` must be finite. Use a very long interval (for example 20 years) AND store `api_grants.expires_at = null`; the middleware treats null as unlimited and our own `api_grants.expires_at` check is the authority for finite choices. Do not rely on the JWT alone. | ASSUMED (design) |
| TTL doc note | Docs say `expires_at` columns are display only because expiry is inside the signed token; to invalidate a token you must revoke it. [CITED] | docs |
| Revocation | Every request goes through `AccessTokenRepository::isAccessTokenRevoked()` which is a DB lookup on `oauth_access_tokens.revoked`. Revoke with `Passport::token()->find($id)->revoke()` or `AccessTokenRepository::revokeAccessToken`. So JWT is stateless only for signature and expiry; revoking is immediate. | [VERIFIED: 13.x Bridge/AccessTokenRepository.php; docs] |
| Last used | Passport does NOT record last-used. Our `api_grants.last_used_at` is updated in the auth middleware, throttled (update only when older than 60 s) to avoid a write per call. fh_app can UPDATE `api_grants`. | design |
| Cookie fallback | `TokenGuard::user()` also authenticates a `laravel_token` cookie when no bearer is present (CSRF checked). We never register `CreateFreshApiToken`, and our middleware must reject any request without an `Authorization: Bearer` header BEFORE the guard runs, so the cookie path is unreachable. Test: valid session cookie + no bearer = 401. | [VERIFIED: 13.x src/Guards/TokenGuard.php lines 62-125] |
| User/client checks | After validating the JWT the guard loads the client (`findActive`) and the user via the provider; a revoked/missing user yields null. It does NOT check `canSignIn()`: add a `User::canSignIn()` check in `EnsureApiTokenActive` (disabled account or child with no e-mail must lose API access immediately). | [VERIFIED: TokenGuard; `User::canSignIn` read from repo] |
| `ignoreRoutes` | `Passport::ignoreRoutes()` exists in 13.x (call in `register()` of a provider). Phase 17 needs no OAuth routes at all, so call it and register none. This also keeps `oauth/*` out of the route list, which the EndpointMatrix tests (every route named, every route with a matrix row and an `access:` rule) would otherwise flag. Phase 18 adds its own `routes/oauth.php`. | [VERIFIED: 13.x Passport.php line ~709; docs] |
| Purge | `php artisan passport:purge` (options `--revoked`, `--expired`, `--hours=N`). Add `Schedule::command('passport:purge --hours=168')->daily()->name('passport-purge')` to `routes/console.php`. Make sure revoked rows are kept long enough for the audit trail needs: our audit stores token ids, so purge of the token row is acceptable, but `api_grants` should keep a tombstone (revoked_at) for the UI. | [CITED: docs] |
| Exceptions | Passport reports OAuthServerException via `report($e)` on invalid bearer (see TokenGuard). Ensure the log context cannot include the Authorization header (Laravel does not log it by default; verify no `Log::debug($request->headers)` anywhere). | [VERIFIED: TokenGuard] |

**Not verified:** exact `install:api` side effects, behaviour of `Passport::personalAccessTokensExpireIn()` under `config:cache`/octane-free php-fpm (should be fine, static per request), whether `passport:keys` file mode satisfies League's key permission check inside the container user (`www-data` uid 82 in prod, uid 1000 in dev). Put all three in the spike checklist.

## Architecture Patterns

### System Architecture Diagram

```
Client (script / AI agent)
  | Authorization: Bearer <JWT>   (no cookie, no session)
  v
nginx -> php-fpm -> bootstrap/app.php `api` group (sessionless)
  ForceJson -> NoStoreDynamicResponses -> RejectNonBearer(401) -> auth:api (Passport TokenGuard:
     JWT signature + exp + DB revoked check) -> EnsureApiTokenActive (api_grants row not revoked/expired,
     user canSignIn, kill switch, mustEnrol 2FA for sensitive) -> SetApiLocale -> throttle:api-token
     -> EnsureCapabilityBound (route must carry a registered capability, else 403 fail-closed)
  v
CapabilityController (invokable, one for all routes; route default `_capability` = name)
  v
CapabilityRunner
  1 scope check (token scopes vs capability scope(s), delete needs `delete`)
  2 AccessGate::allows(user, module, view|edit)  (live DB)
  3 validate input (capability rules)
  4 AuditLogger->record(ApiCall...)  BEFORE handler; throws => 500, no handler (fail closed)
  5 handler(User, validated) -> services / Query classes (record visibility inside)
  v
Resource (allowlisted array) -> JSON  (+ OpenAPI exporter reads same registry; phase 18 MCP reads it too)
```

### Recommended Project Structure
```
app/Api/
  Capability.php            # readonly definition: name, module, scope, level, rules, handler class, covers, annotations
  CapabilityRegistry.php    # all(), find(), forModule(); built from one list per module
  CapabilityRunner.php
  Capabilities/<Module>/*   # one class per capability, invokable handler(User, array): array|Resource
  Resources/<Module>/*      # allowlisted output
  Tokens/ApiTokenService.php  # mint/revoke/list; the only caller of createToken
  Tokens/Lifetime.php       # enum d30,d90,y1,unlimited
  ApiParity.php             # excluded() reasons (production code, imported by test)
  OpenApi/Exporter.php
app/Http/Middleware/Api/    # ForceJson, RejectNonBearer, EnsureApiTokenActive, SetApiLocale, EnsureCapabilityBound
app/Http/Controllers/Api/CapabilityController.php
app/Http/Controllers/Settings/ApiAccessController.php   # web, session; token admin UI
routes/api.php              # loops registry, no closures (route:cache safe)
config/api.php              # keys_path, ttl, throttles, lifetimes
```

### Pattern 1: Closure-free route generation (route:cache safe)
**What:** one invokable controller and per-route defaults.
```php
// routes/api.php  (registered in bootstrap/app.php `then:` like shared-link)
foreach (app(CapabilityRegistry::class)->all() as $cap) {
    Route::match([$cap->method], $cap->uri, CapabilityController::class)
        ->defaults('_capability', $cap->name)
        ->name('api.'.$cap->name);
}
```
Registered in `withRouting(then:)` with `Route::middleware('api')->prefix('api')->group(base_path('routes/api.php'))`. The existing `then:` already does this for `shared-link`. Do NOT call `withRouting(api: ...)` as well, to avoid two registrations and the framework's default api middleware.

### Pattern 2: Middleware group (model on `shared-link`)
Define `$middleware->group('api', [...])` in `bootstrap/app.php`. Deliberately exclude `EncryptCookies`, `StartSession`, CSRF (`PreventRequestForgery`), `AuthenticateSession`, `HandleInertiaRequests`, `BlockDisabledSignIn` (its `Auth::guard('web')->logout()` and `$request->session()` would crash sessionless; replaced by `EnsureApiTokenActive`). `shouldRenderJsonWhen` in `bootstrap/app.php` already forces JSON for `api/*`, and the 403 renderers already skip `api/*` [VERIFIED: bootstrap/app.php]. Still set `Accept: application/json` in `ForceJson` so `Authenticate` throws 401 instead of redirecting to `/login` (`redirectGuestsTo('/login')` is set globally).

### Pattern 3: Runner does the access check (not `RequireAccess`)
`RequireAccess` calls `SensitiveGate` (session recency, `StaleGateResponse`, redirects) and `$request->session()`. Do not reuse it. The runner calls `AccessGate::allows(...)` directly (same class, same live cache) and does its own sensitive checks: kill switch, `api_grants.sensitive_opt_in`, and `SecondFactorPolicy::mustEnrol($user)` (mirror: a user who must enrol a second factor must not use health/finance over the API either; confirm with owner, see Open Questions). Idle re-auth (`SensitiveSession`) has no API equivalent; the compensating control is the explicit sensitive opt-in at token creation (which itself requires a recent-auth web confirmation via the existing `access:recent` rule).

### Pattern 4: Audit through the existing logger
`AuditLogger::record()` validates meta against `AuditEvent::metaKeys()`, max 120 chars, scalars only, and writes with `request()->ip()`. Add events, for example `ApiCall` (meta: `via`, `token`, `capability`, `subject`, `document`, `client`) plus `ApiTokenCreated`, `ApiTokenRevoked`, `ApiAccessChanged` (kill switch), and extend `GROUPS`/`group()` and the audit UI/translations and manual page. `via` is `rest` (phase 18: `mcp`). `token` is the `oauth_access_tokens.id` prefix or the `api_grants` id, never the JWT. For health, copy the subject/document extraction from `RequireAccess::healthSubjectMeta` into a shared helper used by the runner (UUID-validated ids only). Note the `audit_logs` row is the fail-closed write: do not wrap in try/catch (same as `RequireAccess::afterDecision`). Cost: one insert per API call for every module; audit prune (2 years) is the existing policy, flag volume to owner (open question).
Tests already exist for the pattern: `tests/Support/FailingAuditLogger.php` can prove that a failed audit write blocks the handler.

### Anti-Patterns to Avoid
- Putting levels in token scopes or reading permission from JWT claims.
- Capability handlers touching `Model::query()`, `Request`, `Inertia`, `session()`.
- Reusing web controllers or `ListPage`/`GiverListPage` (they return Inertia responses).
- Minting tokens anywhere except `ApiTokenService` (arch test: `createToken` only used there).
- Using `Passport::actingAs()` in the contract matrix; it skips JWT validation, revocation and `api_grants`. Use real tokens from `ApiTokenService` in the matrix and `Passport::actingAs` only in narrow unit tests.

## Repo grounding: existing shape the layer must respect

**Permissions.** `app/Access/AccessGate.php` (request-scoped per-user level cache, `level()`, `allows()`, `forget()`), `Module` (six cases; `audited()` and `sensitive()` both true for Finance/Health), `AccessLevel` (None/View/Edit; the matrix uses labels `view`/`edit`), `Preset` (Parent: todo/wishlist/finance/shopping/recipes Edit, health None; Child/Grandparent: finance and health None; Guest: view only on todo/shopping/recipes), `PermissionService`. Admin has no module access (matrix row `admin` = 403 on modules). Important: the test role `parent` has Health `None`, so health API tests must grant health explicitly. Use `AccessGate::forget` or `app()->forgetScopedInstances()` between permission changes in tests (the existing test does the latter).

**Child accounts.** `User::canSignIn()` is false for a child (no e-mail) and disabled users. "Only parents and admin can create tokens": define as `canSignIn()` AND (is_admin OR user has Preset-parent-equivalent). Presets are stored only as module grants, not a role column; check how "parent" is identified before planning (open question 2).

**Audit.** `app/Audit/AuditEvent.php` (string-backed enum; `metaKeys()` per event; `GROUPS`, `group()`), `AuditLogger::record(event, actor, meta, target, module)`, `AuditEntry` append-only (runtime role fh_app cannot update/delete; DB triggers; prune only by owner via `audit:prune`, 2 years). Meta keys not in the allowlist throw, so add `via`, `token`, `client`, `capability` to the new events' `metaKeys()` and cover them in `tests/Feature/Audit`.

**Route/matrix/arch tests.**
- `tests/Support/EndpointMatrix.php` merges all `tests/Support/EndpointMatrix/*.php` (return `name => [method, uri, params?, data?, expect[7 roles]]`). `tests/Feature/Access/EndpointMatrixTest.php` asserts: every named route has a row (and no unnamed routes), no row without a route, every route declares an `access:` rule (or is in `EnsureRouteDeclaresAccess::FORTIFY_RULES`), 7 roles per row, status per role.
- `/api/*` routes are named routes in `Route::getRoutes()`, so this test will demand a matrix row and `access:` middleware for each. Resolve one of two ways (recommend A): A) give API routes a rule middleware `access:capability` handled by the api group (so the existing test passes) and generate `tests/Support/EndpointMatrix/api.php` rows from the registry with literal per-role expectations; B) teach `applicationRoutes()` to skip names starting with `api.` and cover them in the new `ApiMatrix` test. A keeps one inventory; B is simpler. Decide in plan 17-02. If A, a Bearer-based role loop must be added because that test uses `actingAs` (session guard).
- Arch tests in `tests/Unit/Arch/*ArchTest.php` use Pest `arch()` and file-source checks. Wishlist arch (`WishlistPrivacyArchTest.php`): owner-side namespaces (`App\Wishlist\Catalog`, `...Owner`, `ViewerContext`, `WishAccess`, `Groups`, models `Wish`, `WishlistGroup`...) must not use `WishReservation`, `WishContribution` or `App\Wishlist\Giving`; reservation models may be used only by `App\Wishlist\Giving`, `...Controllers\Wishlist\Giving`, models, factories, Tests\Support. Consequence: split Wishlist capabilities into `App\Api\Capabilities\Wishlist\Owner` (not allowed to touch Giving) and `...\Giving` (allowed), and add `App\Api\Capabilities\Wishlist\Giving` to the `toOnlyBeUsedIn` allowlist in the same commit. Same pattern for `MedicalPrivacyArchTest`, `FinancePrivacyArchTest`, `ShoppingSharePrivacyArchTest` (read each before adding capabilities for its module).

**Shared-link registration** (`bootstrap/app.php`): `withRouting(web:, commands:, health: '/up', then: fn () => Route::middleware('shared-link')->group(base_path('routes/shared-link.php')))`; the group list is defined with `$middleware->group('shared-link', [...])`; `shared-link` routes use `access:public`. Note the `shared-link` routes (`shopping.shared.*`) are already named and in the matrix; they go into `ApiParity::excluded()`.

**Per-module inventory** (route files under `routes/web/*.php`; controllers `app/Http/Controllers/<Module>/`):

| Module | Query/Service layer today | Inline controller queries | Extraction needed |
|---|---|---|---|
| Todo | `app/Tasks/TaskService`, `TaskAccess`, `TaskCompletionService`, `TaskRecurrence`; `Task::visibleTo($user)` scope | 14 sites: `TaskController` (index list with 30-day completed window, member list from `module_permissions`, selected lookup, update/destroy `visibleTo()->findOrFail`, history ~line 133-138), `TaskStatusController`, `TaskSkipController` | New `App\Tasks\TaskQuery` (`board(User)`, `find(User,id)` returning a visible task or null, `assignableMembers()`), controllers rewired to it (behaviour unchanged, web tests must stay green). The `mayEditAtAll`/`canEdit`/`canDelete`/`abortIfClosed` checks currently live in the controller: move to a `TaskService::updateAs(User,...)`/`deleteAs` or have the capability call `TaskAccess` itself. |
| Shopping | `app/Shopping/Queries/ListQuery`, `ListPayload`, `ListService`, `ItemService`, `ListStateService`, `ShoppingAccess`, `ListMembers` | 6 sites (small) | Move lookups into `ListQuery`; share-link controllers excluded |
| Recipes | `app/Recipes/RecipeService`, `RecipeStateService`, `RecipeAccess`, `RecipeVisibility`, `Queries/RecipeQuery`, `RecipePayload` | 4 sites (one import lookup in `RecipeController`) | Small; import (URL/photo import, AI) is a heavier surface: consider excluding or limiting to `recipes.import.*` read in this phase and decide explicitly in ApiParity |
| Wishlist | `Catalog/WishService`, `Giving/*Service`, `WishAccess`, `Groups/GroupService`, `GroupAccess`, `WishlistMembers`, `ViewerContext`, `Catalog/ListPage` and `Giving/GiverListPage` (take `Request`, return Inertia `Response`; have `props()`/`groupProps()` arrays) | 21 sites, nearly all `Wish::query()->findOrFail($wish)` / `WishlistGroup::query()->find()` in Owner/Giving/Groups controllers | New `App\Wishlist\WishQuery`/`WishlistQuery` (user-taking find methods that apply `WishAccess`/`ViewerContext` rules and return null for hidden), and `ListPage::props()`/`GiverListPage` props methods called without `Request` (extract `Request` params like `requested`/`selected` into explicit args). Reservations stay in `Giving` only. |
| Finance | `app/Finance/Queries/*` (Account, Budget, Category, Import, Match, Overview, Recurring, Transaction), `Viewer`, `Visibility`, `MoneyFormat` | 0 in controllers | None. Mask accounts (no IBAN) in the Resource |
| Health | `app/Medical/Queries/*` (DocumentQuery, VisitQuery... ), `Viewer`, `Visibility`, `Documents`, `Export`, `Ai` | 0 in controllers | None, but AI run controllers/jobs and exports need explicit parity decisions |

**Existing rate limiter style:** `RateLimiter::for(...)` in `AppServiceProvider` (shopping-share etc.). Add `api-token` limiters in the same place or `SecurityServiceProvider`, keyed by token id (`$request->user()->token()->id`, with a fallback to a hash of IP for the 401 path), with stricter variants for health, finance and AI runs. Limits live in `config/api.php`. Rate-limit cache is the DB/array cache store; confirm `CACHE_STORE` in prod (not Redis) handles the write rate.

**Settings storage:** `AppSettings` (key/value) is already used for `require_second_factor` (`SecondFactorPolicy`). Store the kill switch there (`api_access` = `on|sensitive_off|off`), enforced in `EnsureApiTokenActive` per request, audited via an `ApiAccessChanged` event. `api_grants` then only needs token metadata.

**Token model (`api_grants`).** Columns: `id`, `user_id`, `token_id` (char 80, unique, FK-like to `oauth_access_tokens.id`, no cascade because purge deletes tokens), `kind` ('personal' now, 'oauth' in 18), `name`, `scopes` (json copy, so the UI does not depend on purged rows), `lifetime` (enum), `expires_at` (null = unlimited), `sensitive_opt_in` boolean, `delete_grant` boolean (or the `delete` scope, pick one; recommend the scope `delete` in `tokensCan` so JWT, DB and grant agree, and mirror it in the table for display), `last_used_at`, `revoked_at`, timestamps. No secrets stored. The JWT is shown once at creation and never stored (Passport stores only the id and scopes).

## Don't Hand-Roll

| Problem | Don't Build | Use Instead | Why |
|---------|-------------|-------------|-----|
| JWT signing/validation/revocation | Own token table + hash lookup | Passport `TokenGuard` | Locked decision; revocation + key handling already done |
| Per-request throttling | Custom counters | `RateLimiter::for` + `throttle:` middleware | Existing pattern in repo |
| Purging expired tokens | Own cron SQL | `passport:purge` | Provided |
| Role/permission decision | A second permission model | `AccessGate` | Single source of truth, live |
| Content-free audit | Writing `audit_logs` rows directly | `AuditLogger` + `AuditEvent` allowlist | Append-only, meta allowlist |
| Pagination | Custom cursors | `cursorPaginate()` on the Query classes (opaque cursor, hard cap on `limit`) | Pagination format is Claude's discretion; recommend cursor pagination with `limit` default 25, max 100 |
| OpenAPI authoring | Handwritten YAML | Registry exporter | Parity with code |

## OpenAPI generation (lightest viable)

Write `App\Api\OpenApi\Exporter` (about 150 lines) plus `php artisan api:openapi` that walks `CapabilityRegistry::all()` and emits OpenAPI 3.1 JSON: path from the route, `operationId` = capability name, `security` bearer, scopes as `x-scopes`, annotations (read-only/destructive) as `x-`, request schema mapped from the capability's Laravel rules via a small allowlisted mapper (`required|string|integer|boolean|date|array|in:|max:|min:|nullable|uuid|email`), response schema from a `schema()` method on each Resource (arrays of field => type, so Resources stay allowlisted). Fail the exporter loudly on an unmapped rule so the test catches new rules. Commit the output to `docs/api/openapi.json` (or `public/`? no: keep it in docs and serve it through the manual page or a gated route) and add a snapshot test: `php artisan api:openapi --check` fails when the committed file differs from the registry. No new dependency. [ASSUMED: design; alternatives scramble/l5-swagger were not evaluated beyond noting that they infer from reflection or annotations rather than from the registry.]

## ApiParity tripwire (concrete design)

```php
// app/Api/ApiParity.php  (production code so phase 18 reuses it)
final class ApiParity {
    /** web route name => reason; every non-API web route must be here or in a capability covers() */
    public static function excluded(): array { return [
        'login' => 'Session sign-in; the API authenticates with tokens',
        'shopping.shared.show' => 'Public share-link page, token-in-URL credential, never exposed',
        'settings.api.index' => 'Token administration is web-only',
        // ... full initial list in plan 17-02
    ]; }
}
```
Test `tests/Feature/Api/ApiParityTest.php` (Pest, no HTTP needed):
1. `$web = array_keys(EndpointMatrix::all())` (all web route names; matrix test already proves it equals the route list) minus names starting `api.`.
2. `$covered = Registry::all()->flatMap->covers()`.
3. Assert: `array_diff($web, $covered, array_keys(excluded()))` is empty (message lists the new route names); `array_intersect($covered, array_keys(excluded()))` is empty; every `covers()`/`excluded()` name exists in `$web` (stale entries fail); every exclusion reason is a non-empty string of at least ~15 characters; every capability declares at least one `covers()` or is explicitly `covers: []` with a reason (API-only reads such as `whoami`).
4. Add a mirror guard so this cannot rot: the test also asserts `EndpointMatrix` row count did not drop below a floor? (not needed; skip).
The test reads names from `EndpointMatrix::all()` rather than the live router to stay independent of route registration order and cached routes; the matrix test already ties the matrix to the real router.
Page routes (`todo.index`) are `covers()` of the list capability (`todo.tasks.list`); Inertia-only routes (`manual.*`, `style`, `locale.update`, `heartbeat.store`, `home`, auth, invite, profile, sessions, push, passkeys, two-factor, reauth, settings admin) go into `excluded()` with reasons. Expect on the order of 200 matrix rows (about 60 matrix files); the first plan produces the real list by running the diff red.

**Role x scope x module matrix (`ApiMatrix`).** Dataset: 7 roles (`Roles::make()`), token scope sets {none, `<m>:read`, `<m>:write`, both, `*` not mintable}, and live level {none, view, edit}. For each capability assert the status from a literal table (401 guest, 403 scope missing, 403 level too low, 404 hidden record, 200/201). Rule of thumb: expected = scope AND level. Generate the cases from the registry but keep expectations as literals per capability class (read/write), never derived from the runner. Include the "demote after minting" case: lower the level in `module_permissions`, `app()->forgetScopedInstances()`, same token now 403.
Existing leak suites (`MedicalLeakSuiteTest`, finance, wishlist reservation) re-run as an API actor: add an "actor adapter" to `tests/Support/MedicalPrivacy.php`/`FinancePrivacy.php`/`WishlistPrivacy.php` that can issue requests with a Bearer token instead of `actingAs`; parameterise the existing suites over `['web','api']` rather than copying them. Read each support class before planning (not read in this session).

**Sessionless test.** Feature tests run with `SESSION_DRIVER=array` (`phpunit.xml`), so a `sessions` table assertion is meaningless by default. In the test: `config(['session.driver' => 'database'])`, count `sessions` rows before/after a successful Bearer call and a 401 call (must be unchanged), and assert `$response->headers->getCookies()` is empty and no `Set-Cookie`. Also: valid session cookie without Bearer = 401; Bearer + cookie ignores cookie; `Cache-Control: no-store`.

**Cached routes/config run.** Add a CI/verification script (`scripts/verify-api-cached.sh` or a documented command) that, in a throwaway compose project: `php artisan route:cache && php artisan config:cache && ./vendor/bin/pest tests/Feature/Api --group=cached && php artisan route:clear && php artisan config:clear`. Closure routes would make `route:cache` fail, so the closure-free registry routes are tested by the command itself. Also check no `env()` calls outside `config/*` in new code (Passport keys path, throttle values) via an arch test.

## Common Pitfalls

### Pitfall 1: Filtered scopes
**What goes wrong:** a scope not in `tokensCan` is silently dropped at mint time, token ends up with fewer rights or none. **Avoid:** `tokensCan` generated from the same enum list the registry uses; `ApiTokenService` asserts `array_diff($requested, $stored) === []`.

### Pitfall 2: Global static TTL
**What goes wrong:** `Passport::personalAccessTokensExpireIn()` leaks into later mints in the same process (tests, queued jobs). **Avoid:** set in `try/finally` in `ApiTokenService` only; reset to the default after.

### Pitfall 3: Web-only middleware in the api group
`BlockDisabledSignIn`, `HandleInertiaRequests`, `SetLocale` (probably session/cookie based) and `RequireAccess::toLogin` all touch the session. **Avoid:** separate api middleware; locale from `$user->preferredLocale()`.

### Pitfall 4: `RequireAccess` recent-auth rules and `EndpointMatrixTest`
Reusing `access:module,...` on API routes drags `SensitiveGate` and session in. **Avoid:** a new `access:capability` rule or skipping `api.*` in the router-derived tests, decided in plan 17-02 (see above).

### Pitfall 5: `route:cache` and closures
Capability routes must not be closures. Registry list must be deterministic (no `app()` state at route time beyond the registry). Use controller class + `defaults()`.

### Pitfall 6: `env()` under `config:cache`
`env()` returns null outside config files once cached. Read keys path, TTLs and limits via `config('api.*')`. Passport's own `config/passport.php` reads `PASSPORT_PRIVATE_KEY` with `env()` inside the config file, which is fine.

### Pitfall 7: Fake revocation and last-used writes
JWT is valid until exp, but revocation is DB-checked; make sure `EnsureApiTokenActive` ALSO checks `api_grants.revoked_at` and `expires_at` so a purged `oauth_access_tokens` row cannot resurrect anything and the UI state equals enforcement.

### Pitfall 8: Sensitive data via collateral channels
Validation errors can echo input (422 body), exceptions can include SQL with bound values (`ScrubbedQueryReport` already handles `medical_*` for QueryException; verify it triggers for the API path), nginx access log URLs (no secrets in URLs; tokens only in headers), and Laravel `Log::` contexts. Add a log-scan test that runs a health write with a marker string and greps the test log and audit rows.

### Pitfall 9: Passport DB checks per request cost
Each call: 1 token lookup (revocation), 1 client lookup, 1 user lookup, `api_grants`, `module_permissions` (cached per request), audit insert, last-used update (throttled). Acceptable at family scale; php-fpm has 4 children (`docker/app/php-fpm-prod.conf`), so keep handlers fast and cap list limits.

### Pitfall 10: Wishlist leakage by extraction
Extracting queries must keep `ViewerContext`/`WishAccess` semantics; a missing owner-side filter leaks reservations. **Avoid:** do the Wishlist extraction as a pure refactor with the existing suites (`ReservationPrivacyTest`, `GroupReservationPrivacyTest`, `OwnerActionsTest`) green before adding capabilities.

## Code Examples

### Minting with per-token lifetime (to be confirmed in the spike)
```php
// Source: Passport 13.x HasApiTokens + Passport::personalAccessTokensExpireIn (src read), docs
public function mint(User $user, string $name, array $scopes, Lifetime $life): array
{
    $previous = Passport::$personalAccessTokensExpireIn;
    Passport::personalAccessTokensExpireIn($life->interval());   // unlimited => CarbonInterval::years(20)
    try {
        $result = $user->createToken($name, $scopes);
    } finally {
        Passport::$personalAccessTokensExpireIn = $previous;
    }
    $token = $result->token;                      // Laravel\Passport\Token
    // assert stored scopes == requested; write api_grants; audit; return [$result->accessToken (show once), $grant]
}
```

### Provider wiring
```php
// AppServiceProvider::register()
Passport::ignoreRoutes();
// boot()
Passport::loadKeysFrom(config('api.keys_path'));
Passport::tokensCan(ApiScopes::all());          // derived from Module::cases(), never hand-written
Passport::tokensExpireIn(CarbonInterval::minutes((int) config('api.access_token_minutes'))); // phase 18; set now
Passport::refreshTokensExpireIn(CarbonInterval::days(30));
```
`config/auth.php` gets `'api' => ['driver' => 'passport', 'provider' => 'users']`. The `User` model adds `HasApiTokens` and `implements OAuthenticatable` (it already uses several traits; check no method name clashes with `PasskeyAuthenticatable`).

### Bearer-only middleware (fail before the guard)
```php
if (! preg_match('/^Bearer\s+\S+$/', (string) $request->header('Authorization'))) {
    return response()->json(['message' => 'Unauthenticated.'], 401, ['WWW-Authenticate' => 'Bearer']);
}
```

## State of the Art

| Old Approach | Current Approach | When Changed | Impact |
|--------------|------------------|--------------|--------|
| `passport:install` + `Passport::routes()` | `install:api --passport`; routes auto-registered unless `ignoreRoutes()` | Passport 12/13 | Do not call `Passport::routes()`; there is none to call |
| Personal access via the `PersonalAccessClient` table | `passport:client --personal`; grant type `personal_access` on the client | Passport 13 (single clients table, `grant_types`) | `createToken` works through the OAuth server; per-token TTL = grant TTL |
| `$token->name` per-token `expires_at` set by hand | `expires_at` is display only; exp lives in JWT | long-standing | Our own `api_grants.expires_at` is the enforcement source |

## Assumptions Log

| # | Claim | Section | Risk if Wrong |
|---|-------|---------|---------------|
| A1 | `install:api --passport` side effects (scaffolds routes/api.php, edits bootstrap) | Passport facts | Spike does the steps by hand, low risk |
| A2 | Per-token TTL via setting the static before `createToken` works (source read, not run) | Passport facts | If false: set `expires_at` in `api_grants` as authority and accept the JWT global TTL (still revoked at purge); spike decides |
| A3 | Unlimited = 20-year JWT exp is acceptable | Passport facts | Owner may prefer a hard max (for example 5 years) |
| A4 | Key files in a mounted secret dir with `loadKeysFrom` satisfy League's file-permission check as php-fpm user | Passport facts | Fall back to `PASSPORT_PRIVATE_KEY` env with base64 in a single-line env var |
| A5 | OpenAPI exporter of about 150 lines is enough (no reflection package) | OpenAPI | More effort if rules are diverse; exporter fails loudly on unmapped rules |
| A6 | `mustEnrol` 2FA rule should also block sensitive API access | Pattern 3 | Owner may want API independent of web 2FA enrolment |
| A7 | "Parent" can be identified (is_admin or parent preset-like grants) | Repo grounding | Token creation gate wrong; read `PermissionService`/`ChildrenController` first |
| A8 | Audit row per API call (every module) is acceptable volume | Pattern 4 | Context says audit every call; owner may want retention tweaks |

## Open Questions (RESOLVED)

1. **Audit retention and volume for API calls.** Existing prune is 2 years for all audit rows; API reads add many rows. Recommendation: keep the policy, add an index on `(event, occurred_at)` if the audit UI slows, ask the owner in phase 19.
   RESOLVED: policy kept (one row per call, 2-year prune); the owner confirms or changes it at the 17-19 checkpoint (item D3).
2. **Who is a "parent" for token creation?** Preset is not stored as a role (only module grants). Recommendation: allowed if `is_admin` or the user's grants equal or exceed the Parent preset (finance view+ and todo edit) and `canSignIn()`; plan 17-01 reads `PermissionService`/`ChildrenController` and picks; list as checkpoint.
   RESOLVED: owner decision 2026-12-03 supersedes this recommendation: only the family admin (`is_admin` and `canSignIn()`) creates, lists and revokes tokens; no parent rule is needed (17-05 ApiTokenService, 17-08 routes `access:admin`).
3. **Delete grant as scope vs column.** Recommend scope `delete` plus a mirrored column.
   RESOLVED: scope `delete` in `tokensCan` (17-01 P-13), mirrored in `api_grants.scopes` for display (17-05); destructive capabilities require it (17-04 contract, 17-06 runner).
4. **Recipes import and Health upload/AI/export capabilities.** Include in API in this phase or list in `excluded()`? Recommend: expose read/CRUD for documents (owner said everything), AI runs rate-limited per token (owner said allowed), exports and bulk upload batches excluded with reasons in the first cut (record in ApiParity; revisit). Ask the owner at the checkpoint.
   RESOLVED: owner said everything is allowed for Health with the scopes: documents, document text, search, exports and AI runs are capabilities (17-17), AI runs rate-limited per token; upload batches, per-person AI consent and the other P-12 items are reasoned exclusions (17-04) presented to the owner at the 17-19 checkpoint.
5. **Token creation requires recent-auth.** Recommend the web `access:recent` rule for the create action (sensitive opt-in) plus an e-mail notice (phase 18 adds email on grant; for PAT send a notification too). Confirm.
   RESOLVED: owner confirmed: `access:recent` on token creation and on the kill switch (17-08 P-07, TOK-04) and an e-mail notice to the creating admin (17-05).

## Environment Availability

| Dependency | Required By | Available | Version | Fallback |
|------------|------------|-----------|---------|----------|
| PHP | host tooling | yes | 8.3.6 | tests run in docker anyway |
| Composer | install | yes | /usr/bin/composer | docker `app` image |
| Docker / compose | tests, spike | assumed yes (project standard) | not probed | — |
| openssl | `passport:keys` in the app image and in test bootstrap | assumed in the php image (not probed) | — | generate keys with PHP `openssl_pkey_new` in test bootstrap |
| Network to packagist | install | yes (packagist API reachable) | — | — |

Missing with no fallback: none found. Docker was not probed in this session.

## Validation Architecture

### Test Framework
| Property | Value |
|----------|-------|
| Framework | Pest 4.7 on PHPUnit 12.5, Postgres `family_hub_test` as `fh_owner` (`phpunit.xml`); Vitest for JS |
| Config file | `phpunit.xml`, `tests/Pest.php` (Feature uses `RefreshDatabase`), `tests/bootstrap.php` |
| Quick run command | `COMPOSE_PROJECT_NAME=fh-p17-<task> docker compose run --rm app ./vendor/bin/pest tests/Feature/Api tests/Unit/Arch/ApiArchTest.php` |
| Full suite command | `COMPOSE_PROJECT_NAME=fh-p17-full docker compose run --rm app ./vendor/bin/pest` then `docker compose down -v` |
| Cached run | `... app sh -c "php artisan route:cache && php artisan config:cache && ./vendor/bin/pest tests/Feature/Api; php artisan route:clear; php artisan config:clear"` |
| Style | `docker compose run --rm app ./vendor/bin/pint --test` |
| JS | `npx vitest run tests/js/manual tests/js/help` (coverage tests named in CLAUDE.md) |

### Phase Requirements to Test Map
| Req | Behavior | Test Type | Command / file | Exists? |
|-----|----------|-----------|----------------|---------|
| CAP-01 | Registry integrity: unique names, scope in `tokensCan`, rules present, annotations, handler resolvable | unit | `tests/Unit/Api/RegistryIntegrityTest.php` | Wave 0 |
| CAP-02 | Runner order: scope, level, validation, audit-before-handler, audit failure blocks handler | feature | `tests/Feature/Api/CapabilityRunnerTest.php` (use `tests/Support/FailingAuditLogger.php`) | Wave 0 |
| CAP-03 | Parity tripwire | feature | `tests/Feature/Api/ApiParityTest.php` | Wave 0 |
| CAP-04 | No `Model::query()`, `Request`, `Inertia`, `session` in capabilities; `createToken` only in `ApiTokenService`; no `env()` in new code | arch | `tests/Unit/Arch/ApiArchTest.php` | Wave 0 |
| TOK-01..04 | Mint with lifetime/scopes/delete grant, unlimited warning data, list shows last_used, only parents/admin, child refused, health/finance default off | feature | `tests/Feature/Api/Tokens/*Test.php`, `tests/Feature/Settings/ApiAccessTest.php` | Wave 0 |
| TOK-05 | Kill switch all/sensitive, disconnect all, effect on next call | feature | `tests/Feature/Api/KillSwitchTest.php` | Wave 0 |
| TOK-06 | Purge scheduled; revoked token 401 next call | feature | `tests/Feature/Api/RevocationTest.php`, schedule assertion | Wave 0 |
| API-01 | Sessionless: no session row, no Set-Cookie, cookie-only 401, JSON, no-store | feature | `tests/Feature/Api/SessionlessTest.php` | Wave 0 |
| API-02 | 7 roles x scope x level x module contract matrix incl. demotion | feature | `tests/Feature/Api/ApiMatrixTest.php` | Wave 0 |
| API-03 | Leak suites as API actor (health subjects, finance accounts masked/no IBAN, wishlist reservations 404) | feature | parameterised `MedicalLeakSuiteTest` etc. via support adapters | adapt |
| API-04 | Throttle per token, stricter health/finance/AI | feature | `tests/Feature/Api/ThrottleTest.php` | Wave 0 |
| API-05 | Audit row content (ids only, no payload, no token), no body logging | feature | `tests/Feature/Api/ApiAuditTest.php`, log scan | Wave 0 |
| API-06 | OpenAPI export matches committed file; docs published | feature | `php artisan api:openapi --check` in `tests/Feature/Api/OpenApiTest.php` | Wave 0 |
| Docs rule | Manual/help coverage | js + pest | `tests/js/manual/ManualCoverage.test.js`, `tests/js/help/HelpCoverage.test.js`, `tests/Feature/Manual` | exists |
| Existing | EndpointMatrix still green | feature | `tests/Feature/Access/EndpointMatrixTest.php` | exists |

### Sampling Rate
- **Per task commit:** the module's Api feature tests plus its existing module suite (for extractions).
- **Per wave merge:** all `tests/Feature/Api`, `tests/Unit/Arch`, `tests/Feature/Access`, Wishlist/Medical/Finance leak suites.
- **Phase gate:** full suite plus cached-routes run, Pint, vitest coverage tests green before `/gsd-verify-work`.

### Wave 0 Gaps
- [ ] Test key bootstrap: generate a throwaway RSA key pair into `storage/` (gitignored) in `tests/bootstrap.php` or a helper (no PEM committed; repo is public) and `Passport::loadKeysFrom` it in the test environment.
- [ ] `tests/Support/ApiActor.php` (mint real token for a user with scopes, return Bearer header) and personal-access-client creation in test setup.
- [ ] Adapters so the existing privacy suites can run with the API actor.
- [ ] `tests/Support/EndpointMatrix/api.php` or skip rule (decision in 17-02).

## Security Domain

### Applicable ASVS Categories
| ASVS Category | Applies | Standard Control |
|---------------|---------|-----------------|
| V2 Authentication | yes | Passport JWT, `canSignIn()`, token shown once, recent-auth for creation |
| V3 Session Management | yes | sessionless group, cookies rejected, token revocation immediate |
| V4 Access Control | yes | scope AND live AccessGate AND record visibility, fail-closed `EnsureCapabilityBound` |
| V5 Input Validation | yes | Laravel validation per capability, allowlisted Resources |
| V6 Cryptography | yes | RSA keys by Passport, never hand-rolled; keys out of repo, per environment |
| V7 Logging | yes | content-free audit, Authorization redacted, no body logs on health/finance |

### Known Threat Patterns
| Pattern | STRIDE | Standard Mitigation |
|---------|--------|---------------------|
| Stale permission via JWT claims | Elevation | permissions read live per request |
| Hidden-record probing (IDs) | Info disclosure | 404 identical to unknown id, as the web leak suites |
| Token theft | Spoofing | revocation per request, lifetimes, sensitive opt-in, kill switch, per-token throttle |
| Scope drop/typo | Tampering | assert stored scopes, registry test vs `tokensCan` |
| Cookie/CSRF riding on API | Spoofing | Bearer-only gate before guard, no `laravel_token` |
| Prompt-injection via stored text (phase 18/19 main) | Tampering | not in scope here; return data only, no instructions |
| Secrets in logs | Info disclosure | nginx and Laravel redaction test |

## Risks and Recommended Plan/Wave Breakdown

Risk ranking: (1) Wishlist/Todo extraction regressions (leaks), (2) Passport TTL/keys behaviour differing from source reading, (3) `EndpointMatrixTest` interaction with `api.*` routes, (4) scope creep in Health (exports, upload batches, AI), (5) audit volume, (6) docs/i18n workload (three languages for tokens page, manual, help tips, audit event labels).

| Wave | Plan | Owns (files) | Depends |
|---|---|---|---|
| 0 | 17-01 Passport spike + auth skeleton decisions | `composer.json/lock`, `config/auth.php`, `config/api.php`, `app/Models/User.php` (trait), `AppServiceProvider` wiring, migrations (passport publish), keys handling in `compose.server.yaml`/deploy docs, `.gitignore`, `api:ensure-client` command; produces spike notes (TTL, key perms, purge) | none |
| 1 | 17-02 Capability skeleton + `ApiParity` (red) | `app/Api/Capability*.php`, `CapabilityRegistry`, `ApiParity` full exclusion list, `tests/Feature/Api/ApiParityTest.php`, `RegistryIntegrityTest`, `ApiArchTest`, decision on `access:capability` vs skip rule | 17-01 |
| 1 (parallel, disjoint files) | 17-03 Todo + Wishlist extraction (pure refactor) | `app/Tasks/TaskQuery.php` + 3 Todo controllers; `app/Wishlist/*Query` + `ListPage`/`GiverListPage` + Wishlist controllers; `WishlistPrivacyArchTest` untouched here | 17-01 not needed; run before module capabilities |
| 2 | 17-04 Auth core | `bootstrap/app.php` (group, `then:`), `app/Http/Middleware/Api/*`, `CapabilityRunner`, `CapabilityController`, `routes/api.php`, `ApiTokenService`, `api_grants` migration + model, `AuditEvent` additions + lang, throttles, kill-switch setting, `todo.tasks.list` end-to-end, `SessionlessTest`, revocation tests | 17-02 |
| 3 | 17-05 To-do + Shopping capabilities | `app/Api/Capabilities/Todo|Shopping`, Resources, tests, matrix rows | 17-03, 17-04 |
| 3 | 17-06 Recipes + Wishlist capabilities | as above; Wishlist split Owner/Giving with arch allowlist edit | 17-03, 17-04 |
| 4 | 17-07 Finance capabilities | masked accounts, no IBAN; Finance leak suite as API actor | 17-04 |
| 4 | 17-08 Health capabilities | subjects, records, documents (`health:documents`), AI runs rate-limited, audit with subject; Medical leak suite as API actor | 17-04 |
| 5 | 17-09 Settings > API access UI + kill switch UI | `ApiAccessController`, `routes/web/settings-api.php`, `resources/js/Pages/Settings/ApiAccess.vue`, EndpointMatrix rows `settings-api.php`, `routes/console.php` purge | 17-04 |
| 5 | 17-10 Docs, i18n, OpenAPI | `resources/manual/{en,sk,pl}/*.json` (new topic + `covers`), `resources/help/*.json` + `topics.json`, `Exporter` + `docs/api/openapi.json`, cached-routes script | 17-05..09 |

Merge order: 17-01 -> 17-02 and 17-03 -> 17-04 -> 17-05/06 -> 17-07 -> 17-08 -> 17-09 -> 17-10. Plans in the same wave must not both edit `bootstrap/app.php`, `AuditEvent.php`, `AppServiceProvider.php`, `EndpointMatrix` files, or `routes/console.php`; 17-04 and 17-09 own those respectively (give each later plan its own registry file per module, as the repo does with `routes/web/*.php`).

### Owner checkpoints (human-verify)
1. After 17-01: confirm package install on the branch and the key-storage approach (secret mount path on the servers; owner touches `/opt/family-hub*/secrets`). Generating keys on production is an owner/ops action, not an agent action.
2. Before 17-08 (Health): confirm the Health scope of the first cut (exports, upload batches, AI runs, documents) and the per-person visibility default already decided.
3. After 17-09: owner clicks through the token UI on staging (TTL choice, warnings, revoke, kill switch) and reviews SK/PL drafts (native review).
4. Before merge to `main`: nothing is deployed to production in this phase (rollout is phase 19), but the Passport migrations run on deploy; confirm that this is acceptable (it creates tables only, no data).

## Sources

### Primary (HIGH)
- https://laravel.com/docs/13.x/passport: install, keys, ignoreRoutes, scopes, personal access tokens, purge (page truncated past 100000 chars, "Checking Scopes" section not read)
- https://raw.githubusercontent.com/laravel/passport/13.x/src (HasApiTokens, PersonalAccessTokenFactory, Bridge/PersonalAccessGrant, Bridge/AccessTokenRepository, Bridge/ScopeRepository, Guards/TokenGuard, Passport.php, PassportServiceProvider.php, migrations, config/passport.php)
- Packagist p2 API: laravel/passport v13.12.0 (2026-11-12), requires PHP ^8.2
- Repo files read: `bootstrap/app.php`, `routes/web.php`, `routes/shared-link.php`, `routes/console.php`, `app/Access/*`, `app/Http/Middleware/{RequireAccess,EnsureRouteDeclaresAccess,BlockDisabledSignIn,NoStoreDynamicResponses}.php`, `app/Security/{SensitiveGate,SecondFactorPolicy}.php`, `app/Audit/{AuditEvent,AuditLogger}.php`, `app/Models/AuditEntry.php`, `tests/Support/{EndpointMatrix,Roles}.php`, `tests/Feature/Access/EndpointMatrixTest.php`, `tests/Unit/Arch/*` (Wishlist, Security), `compose.server.yaml`, `docker/postgres/init/01-roles.sh`, controllers/Query dirs per module

### Secondary (MEDIUM)
- `.planning/research/*` milestone research (not re-read in full; SUMMARY.md read)

### Tertiary (LOW)
- None used

## Metadata

**Confidence breakdown:**
- Standard stack: HIGH (one package, version verified)
- Passport behaviour: MEDIUM (source-read, not executed; per-token TTL and key permissions to confirm in spike)
- Repo architecture and extraction list: MEDIUM-HIGH (controllers sampled by grep counts and reading Todo; Shopping/Recipes/Wishlist counts from grep only, privacy support classes not read)
- Test strategy: MEDIUM-HIGH
- Pitfalls: MEDIUM

**Research date:** 2026-12-03
**Valid until:** 2026-12-31 (Passport 13.x is moving; re-check `composer outdated` at spike time)
