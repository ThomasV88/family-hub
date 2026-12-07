# Architecture Patterns: API + MCP layer (milestone v1.2)

**Domain:** token-secured REST API and remote MCP server inside an existing Laravel 13 / Inertia app
**Researched:** 2026-12-03
**Overall confidence:** MEDIUM-HIGH for integration points (read from this repo), MEDIUM for Passport / laravel/mcp behaviour (docs read, not run), LOW where marked.

## 0. What the codebase tells us (grounding)

| Fact | Where | Consequence for v1.2 |
|---|---|---|
| Permissions are one live, per-request lookup: `AccessGate::level/allows` over `module_permissions`; admin never implies module access | `app/Access/AccessGate.php`, `app/Access/Module.php` (6 modules: todo, wishlist, finance, health, shopping, recipes) | Tokens must NOT carry permissions. Effective right = token scope AND live `AccessGate` level. Revoking a grant or changing a preset narrows every token instantly. |
| Every route needs an `access:` rule; `EnsureRouteDeclaresAccess` (in the `web` group) answers 403 otherwise, `FORTIFY_RULES` maps package routes | `app/Http/Middleware/RequireAccess.php`, `EnsureRouteDeclaresAccess.php`, `bootstrap/app.php` | Package routes (Passport, laravel/mcp) arrive without an `access:` rule. In the `web` group they will 403; outside it nothing checks them. Register them ourselves or wrap them. |
| `RequireAccess` for health/finance calls `SensitiveGate` (session re-auth freshness, 2FA enrol) and writes the audit row BEFORE the controller, fail-closed | `RequireAccess::afterDecision`, `app/Security/SensitiveGate.php` | `SensitiveGate` is session based and cannot run for a bearer token. Replace with: consent-time re-auth + explicit opt-in scope + a token-aware audit path. |
| Controllers return Inertia/redirects and hold inline queries (e.g. `Task::query()->visibleTo($user)` inside `TaskController::index`); validation lives in `FormRequest`s (`app/Http/Requests/<Module>/`) | `app/Http/Controllers/Todo/TaskController.php`, `app/Http/Requests/Todo/StoreTaskRequest.php` | Controllers cannot be reused for JSON. Reuse the layer below them: domain services (`TaskService`, `ListService`, `RecipeService`...) and Query classes (`app/Finance/Queries`, `app/Medical/Queries`, `app/Shopping/Queries`, `app/Recipes/Queries`). Todo and Wishlist reads are partly inline and need extraction. |
| 61 route files under `routes/web/*.php`, about 251 route declarations, each with a literal row in `tests/Support/EndpointMatrix/*.php` (7 roles per row) | `routes/web.php` (glob loader), `tests/Feature/Access/EndpointMatrixTest.php` | New API routes appear in `Route::getRoutes()`, so the existing "every named route has a matrix row / no unnamed routes" tests will fail until handled. This is the hook we extend. |
| A sessionless precedent exists: `shared-link` middleware group + `routes/shared-link.php` registered through `withRouting(then:)`, with an arch test that fences the public side off from users/sessions/other modules | `bootstrap/app.php`, `tests/Unit/Arch/ShoppingSharePrivacyArchTest.php` | Copy the pattern for the `api` group. |
| `bootstrap/app.php` already has `shouldRenderJsonWhen(... $request->is('api/*'))` and the 403 renderers skip `api/*` | `bootstrap/app.php` lines in `withExceptions` | `/api/*` was anticipated; JSON errors need no new exception plumbing. MCP and OAuth paths need adding to the same predicate. |
| No Sanctum/Passport/MCP package installed. Present: `firebase/php-jwt` 7.2, `web-token/jwt-library` 4.2 (passkeys), `league/*` | `composer.json` | Passport (league/oauth2-server) is a new dependency. Do not hand-roll an OAuth server. |
| Audit: `AuditLogger::record(AuditEvent, actor, meta[], target, module)` with per-event meta allowlist, content-free, scalar <=120 chars; `AuditEvent` has `HealthRead/Write`, `FinanceRead/Write`, `AccessDenied` | `app/Audit/AuditLogger.php`, `AuditEvent.php` | Add API events and meta keys (`via`, `token`, `client`, `capability`); never log arguments or results. |
| nginx: `laravel-locations.conf` has per-route `client_max_body_size` locations for uploads, `location ~ /\.(?!well-known) deny`, pinned `fastcgi-app.conf`; php-fpm `pm.max_children = 4` | `docker/nginx/snippets/laravel-locations.conf`, `docker/app/php-fpm-prod.conf` | `/.well-known/*` already reaches `index.php`. 4 fpm children make long-lived SSE connections dangerous: MCP must be stateless request/response JSON. |
| Rate limiters registered in `AppServiceProvider`/`SecurityServiceProvider` via `RateLimiter::for` | `app/Providers/` | Add `api` and `mcp` limiters keyed by token id, not IP. |
| Project rule: every user-visible change updates the manual (`resources/manual/<locale>/`) and help tips in en/sk/pl | `CLAUDE.md` | The settings "API access / Connected apps" page and consent screen need manual topic + help tips (3 languages). |

## 1. Recommended architecture

One core, two thin transports, one auth model.

```
                        +---------------------------+
 REST client  --------> | routes/api.php            |---+
 (Bearer JWT)           |  (generated from registry)|   |
                        +---------------------------+   |     +------------------------------+
                                                         +---> | App\Api\Capabilities\*       |
                        +---------------------------+   |     |  one class per operation:    |
 MCP client  --------> | /mcp  (JSON-RPC over POST) |---+     |  name, module, level, scope, |
 (Bearer JWT, OAuth)    |  tools/list, tools/call   |         |  input rules, handler        |
                        +---------------------------+         +--------------+---------------+
                                                                              |
                          CapabilityRunner: (1) scope check (2) live AccessGate check
                          (3) validate (4) audit (5) call handler            |
                                                                              v
                                                     existing domain services + Query classes
                                                     (TaskService, ListService, RecipeService,
                                                      Finance\Queries\*, Medical\Queries\*, ...)
```

Key rule: **REST and MCP never contain business logic or permission logic.** Both call `CapabilityRunner::run(Capability, User, array $input, Transport)`. REST is route -> runner; MCP `tools/call` -> runner. Because both are generated from the same registry, they cannot drift from each other, and the parity test (section 6) guarantees the registry cannot drift from the web app.

### Component boundaries

| Component | New / Modified | Responsibility | Talks to |
|---|---|---|---|
| `app/Api/Capability.php` (base class/attribute) | NEW | Declares name (`todo.tasks.create`), `Module`, `AccessLevel`, derived scope (`todo:write`), `sensitive`, `destructive`, summary/description, input rules, output resource, `covers` = list of web route names it replaces | Registry, Runner |
| `app/Api/Capabilities/<Module>/*.php` | NEW | Handler per operation. Signature `handle(User $actor, array $input): array`. Calls only services/Query classes, never `Request`, never Inertia | Domain services, Query classes |
| `app/Api/CapabilityRegistry.php` | NEW | Discovers capabilities (explicit list per module in `app/Api/Capabilities/<Module>/_index`, no filesystem magic at runtime so `route:cache` stays safe), exposes `all()`, `forScopes()`, `byName()` | REST route loader, MCP server, parity test, OpenAPI export |
| `app/Api/CapabilityRunner.php` | NEW | The single enforcement point: scope, live `AccessGate::allows`, validation (Laravel `Validator` from the capability's rules, same rule objects as the FormRequests where possible), audit write, handler call, error mapping | `AccessGate`, `AuditLogger`, handlers |
| `app/Api/Schema/RulesToJsonSchema.php` | NEW | Convert Laravel validation rules to JSON Schema for tool `inputSchema` and OpenAPI (small converter over a restricted rule vocabulary; unsupported rule fails a unit test, not production) | MCP, OpenAPI |
| `routes/api.php` | NEW | Loops `CapabilityRegistry::all()`, registers `Route::{method}('/api/v1/...')->name('api.<capability>')->middleware(['api.scope:...'])` | Runner |
| `app/Http/Controllers/Api/CapabilityController.php` | NEW | One invokable controller: resolve capability from route default, call runner, return JSON via resources | Runner |
| `app/Mcp/*` (server, `RegistryTool`) | NEW | JSON-RPC endpoint. `tools/list` filtered by token scopes AND live grants; `tools/call` -> runner. Annotations: `readOnlyHint` = `level == view`; `destructiveHint` for deletes; `idempotentHint` where true | Registry, Runner |
| `app/Http/Middleware/Api/*` | NEW | `AuthenticateApiToken`-style wrappers over Passport `auth:api`, `RequireApiScope`, `ApiLocale`, `ApiNoStore`, `AuditApiUse` (see section 3) | Passport guard |
| `app/Models/ApiGrant.php` + `api_grants` table | NEW | Per user+client consent record (see section 2) | Passport tables |
| `app/Http/Controllers/Settings/ApiAccessController.php` + `routes/web/settings-api-access.php` + `resources/js/Pages/Settings/ApiAccess.vue` | NEW | List/create/revoke personal tokens, list/revoke connected apps, last used | Passport, `ApiGrant` |
| `app/Http/Controllers/OAuth/*` + `routes/oauth.php` | NEW | Authorize/approve/deny (web session), token, discovery; Inertia consent page with scope narrowing | Passport/league server, `ApiGrant` |
| `app/Access/AccessGate.php` | UNCHANGED | Reused as-is | |
| `app/Access/Module.php` | MODIFIED (small) | Optional helpers `scopeName(AccessLevel)`; no behaviour change | |
| `app/Http/Middleware/RequireAccess.php` | MODIFIED (small) | Not reused for API. Extract `afterDecision()` audit logic to a shared `AuditsModuleAccess` helper so API reads/writes of health/finance write the same `HealthRead/Write`, `FinanceRead/Write` rows (plus `via=api`, `token`) | `AuditLogger` |
| `app/Audit/AuditEvent.php` | MODIFIED | Add `ApiTokenCreated`, `ApiTokenRevoked`, `ApiGrantApproved`, `ApiGrantRevoked`, `ApiCall`, `ApiDenied`; extend `metaKeys()` | |
| `bootstrap/app.php` | MODIFIED | `withRouting(api: ..., then: ...)` or a second `Route::middleware('api-token')->group(routes/api.php)`; new middleware groups; extend `shouldRenderJsonWhen` to `mcp`, `oauth/token`, `.well-known/*` | |
| Domain controllers/services for Todo, Wishlist reads | MODIFIED | Extract inline queries into Query classes (Todo: `app/Tasks/Queries/TaskListQuery`, mirrors `app/Finance/Queries`) so UI and API share them. Do this refactor with the UI controller calling the new class, covered by existing Todo feature tests | Controllers, Capabilities |
| Finance/Medical/Shopping/Recipes controllers | MODIFIED only where a payload is built inline | They already have Query classes; add thin JSON-shaping next to them rather than touching controller output | |
| `tests/Support/EndpointMatrix.php` | MODIFIED | `ignored()` gains the framework/OAuth public endpoints with reasons; add `ApiMatrix` (section 6) | |
| `docker/nginx/snippets/laravel-locations.conf` | MODIFIED | Section 7 | |

### Why Passport, and how it is bent to fit

Use **laravel/passport 13** (docs verified: `install:api --passport`, `Passport::authorizationView`, PKCE, scopes via `Passport::tokensCan`, personal access tokens, `passport:purge`, replaceable models) as the one token store for both phases:

- Phase 1 manual tokens = Passport **personal access tokens** (`createToken(name, scopes)`), JWT, revocable, listed in settings.
- Phase 2 OAuth = Passport authorization code + PKCE with the same `oauth_access_tokens` table and same `auth:api` guard.

Do NOT use the stock Passport routes. Call `Passport::ignoreRoutes()` (MEDIUM: exists in current Passport, verify on install) and register `routes/oauth.php` ourselves, so each route carries a name, an `access:` rule and a matrix row, and `/oauth/token` is in a sessionless group (no cookies, no CSRF, so no `_previous.url` session writes like the `/s/` precedent).

Use **laravel/mcp** only for the MCP protocol surface (initialize, lifecycle, JSON-RPC errors, `tools/list`/`tools/call`, annotations as attributes `#[IsReadOnly]`, `#[IsDestructive]`, `#[IsIdempotent]`), with ONE generic `RegistryTool` that wraps a `Capability`. Spike at phase 2 start (half a day): can `Server::$tools` take instances or a `tools()` callback so tools are generated from the registry (MEDIUM: docs show class-per-tool; instance support unverified)? If not, generate tool classes with an artisan command committed to the repo and gate with the parity test, or fall back to a ~300-line hand-written JSON-RPC controller. Either way tools stay registry-driven. Note the package's `Mcp::oauthRoutes()` registers discovery + public dynamic client registration; per the locked decision (separate clients/callbacks per platform) call it with `registration: false` or register our own discovery and pre-create clients (see section 2). `Mcp::web` also registers its own routes (names unverified): they must be named/ignored so `EndpointMatrixTest` stays green.

## 2. Where tokens, clients and grants live

| Table | Source | Contents / notes |
|---|---|---|
| `oauth_clients` | Passport migration | One row per platform: `chatgpt-ios`, `claude`, optional `gemini`, `inspector-dev`. Public clients (PKCE only). Exact redirect URIs per row. No dynamic registration in production. |
| `oauth_auth_codes` | Passport | Short-lived (10 min) codes bound to PKCE challenge; S256 only (reject `plain`). |
| `oauth_access_tokens` | Passport | JWT id, `user_id`, `client_id`, `scopes` (JSON), `revoked`, `expires_at`. Personal tokens live here too (`client_id` = personal client). Lifetime: OAuth access 1 h, PAT up to 90 days (owner-chosen at creation, max 1 year). Passport default is 1 YEAR for access tokens: override explicitly with `Passport::tokensExpireIn`. |
| `oauth_refresh_tokens` | Passport | Rotating, 30 days. |
| `oauth_device_codes` | Passport | Unused; leave the grant disabled. |
| `api_grants` | NEW (our migration) | `id, user_id, client_id (nullable for PAT), granted_scopes json, created_at, last_used_at, revoked_at`. This is the consent ledger behind "Connected apps" and the place where scope narrowing at consent is stored (Passport's stock approve step grants exactly the requested scopes; our approve controller intersects with the user's unchecked boxes). At request time: effective scopes = JWT scopes AND `api_grants.granted_scopes` (not revoked) AND live `AccessGate`. Revoking a grant revokes all its tokens/refresh tokens in one transaction. |
| `audit_entries` | existing (`app/Models/AuditEntry.php`) | No schema change: `meta` is JSON; add keys `via` (`rest`/`mcp`), `token` (JWT id), `client`, `capability`. Only names and ids, never arguments or response data. |
| Passport signing keys | env/secret, NOT the repo | `PASSPORT_PRIVATE_KEY` / `PASSPORT_PUBLIC_KEY` per environment (staging and prod different), supplied through the compose env like other secrets; app and worker containers need the same keys if the worker ever verifies tokens (it should not). |

Scope vocabulary (module + direction, derived from `Module` + `AccessLevel`, so a new module gets scopes automatically):
`todo:read, todo:write, wishlist:read, wishlist:write, shopping:*, recipes:*, health:read, health:write, finance:read, finance:write`. `health:*` and `finance:*` are `sensitive()` modules (`Module::sensitive()` already exists): they are never in default scopes and the consent page renders them as unchecked, separate "sensitive data" toggles. `write` implies `read` is NOT assumed; `edit` capability requires `*:write`, view capability accepts `*:read` or `*:write`.

Provisioning rule at consent/creation (server side, not UI only): drop any requested scope whose module the user's live level does not allow (`levels(user)`), so a child with no finance grant cannot even hold `finance:read`. This is defence in depth; the runtime check still runs.

## 3. Middleware stack and route registration

Two new groups, both modelled on `shared-link` in `bootstrap/app.php` (no `StartSession`, no `EncryptCookies`, no CSRF, no `HandleInertiaRequests`):

```
api (routes/api.php, prefix /api/v1) and mcp (routes/ai.php or routes/mcp.php, /mcp):
  1. ApiNoStore            (reuse NoStoreDynamicResponses; wraps everything so 401/403/429 are no-store)
  2. ForceJsonResponse     (Accept: application/json; RFC 6750 WWW-Authenticate on 401 incl. resource_metadata URL for MCP)
  3. auth:api              (Passport JWT guard; checks signature, expiry, revoked row; refuses disabled users, same rule as BlockDisabledSignIn)
  4. ApiGrantActive        (api_grants not revoked; sets request attributes: token id, client id, effective scopes)
  5. throttle:api | mcp    (RateLimiter::for keyed by token id; sensitive capabilities get a lower bucket)
  6. ApiLocale             (locale from the user's stored preference, never cookie/session)
  7. route/transport specifics -> CapabilityRunner: scope check -> AccessGate live check -> validation -> AuditApiUse -> handler
```

- `EnsureRouteDeclaresAccess` is a web-group middleware, so it does not run here. Replace it with an equivalent fail-closed guard, `EnsureCapabilityBound`: a route in the api group without a capability binding answers 403. Keep the arch test that checks it (section 6).
- Do not use `access:module,...` string rules on API routes: `RequireAccess` calls `SensitiveGate` (session) and redirects to login for guests. The runner calls `AccessGate::allows($user, $module, $level)` directly (the same service the UI uses), which makes "API sees no more than the UI" structural rather than conventional.
- Where UI visibility is row-level (task `visibleTo`, wishlist reservation hidden from recipient via `app/Wishlist/ViewerContext.php`, finance/medical `Viewer`/`Visibility`, `ShoppingAccess`, `RecipeAccess`), handlers MUST obtain data through the same Query/Service entry points taking the `User`. Ban `Model::query()` directly in `app/Api/Capabilities` with an arch test (section 6).
- Sessionless proof: add an arch/feature test that a request to `/api/v1/*` and `/mcp` creates no `sessions` row and sends no `Set-Cookie`.
- Audit: write BEFORE the handler, fail closed, same as `RequireAccess::afterDecision`, for sensitive modules (reuse `HealthRead/Write`, `FinanceRead/Write` + `via/token/client`). For other modules write one `ApiCall` row before the handler too ("audit every use" is locked); for MCP audit only `tools/call` (not `initialize`/`tools/list`). Denials write `ApiDenied` (module, capability) without content. Token create/revoke and grant approve/revoke write their own events inside the same DB transaction as the change (pattern from `PermissionService::save`).
- Token lifecycle hooks: revoke all of a user's tokens when the account is disabled/deleted, a password reset happens (`password_reset` event exists), or the user's second factor is reset. Implement as listeners in `app/Listeners/`.
- 2FA policy: at token creation and at OAuth approve, require `SecondFactorPolicy::mustEnrol($user) === false` and recent re-auth (`access:recent`, existing rule, `RequireAccess` `recent` branch) before a health/finance scope is granted. This replaces the per-request `SensitiveGate` for bearer calls.

## 4. Reusing domain logic without duplicating controllers

Layering to enforce:

```
Inertia controller  \
                     >--  Query class / Domain service (takes User)  --> Eloquent  (visibility scopes live HERE)
Api Capability      /
```

1. Controllers are not touched except where they hold inline queries. Extract (Todo first) into `app/<Module>/Queries/*`; the controller then calls the extracted class. Existing feature tests are the regression net. Do not refactor modules the API does not need yet.
2. Writes: call the same service the controller calls (`TaskService::create/update`, `TaskCompletionService`, `ListService`, `ItemService`, `RecipeService`, finance transaction services, medical record services). Validation rules: move rule arrays from `FormRequest::rules()` into a static `rules()` on a rules class used by both the `FormRequest` and the capability, so the API cannot accept input the UI would reject (or vice versa). Where a `FormRequest` has `prepareForValidation` normalisation (e.g. `StoreTaskRequest` trims title, casts recurrence numbers), move that to the shared class too.
3. Output: API Resources (`app/Http/Resources/Api/*`) with an explicit field allowlist per capability. Never serialise models. Strip what the UI hides (emails in member pickers: the UI returns names only; wishlist reservations for the recipient).
4. What is excluded in v1.2 (declared in the parity exclusion list with a reason): admin/settings (members, invitations, audit viewer, security, passkeys, 2FA, sessions, AI agent settings, help texts), auth routes (Fortify, Google), AI OCR runs and bulk (cost, subscription quota, untrusted-document risk, per `CLAUDE.md` AI safety constraints), medical document binary upload/download (needs own body limits, defer; metadata and extracted text via `app/Medical/Queries/DocumentTextQuery` only if the owner wants it), push subscriptions, manual/help pages, shared-link `/s/*` routes, share-link management (a secret-creating action: do not hand to agents without an explicit decision).

## 5. Capability registry: single source of truth

A capability is a PHP class (or a registered value object) so it is greppable and testable:

```php
final class ListTasks extends Capability
{
    public function name(): string { return 'todo.tasks.list'; }
    public function module(): Module { return Module::Todo; }
    public function level(): AccessLevel { return AccessLevel::View; }   // scope todo:read, MCP readOnlyHint
    public function covers(): array { return ['todo.index']; }          // web route names this serves
    public function rules(): array { return TaskListRules::rules(); }
    public function handle(User $actor, array $input): array { return app(TaskListQuery::class)->for($actor, $input); }
}
```

From one registration you get: REST route (`routes/api.php` loop), MCP tool (name, description, JSON Schema from rules, annotations), OpenAPI document (phase 3), scope list for the consent page, and the matrix scaffold for tests. HTTP verb and path derive from a small naming convention (`list/show -> GET`, `create -> POST`, `update -> PATCH`, `delete -> DELETE`), with an explicit override.

MCP tool naming: use `snake_case` `module_verb_object` (e.g. `todo_list_tasks`); some clients restrict tool name characters (LOW-MEDIUM: verify with ChatGPT/Claude in phase 3). Keep descriptions short and written for an LLM; the tool list is part of the context cost of every conversation, so keep sensitive tools hidden from `tools/list` when the token lacks that scope.

## 6. Tests: extending the endpoint matrix and arch tests

Existing mechanism to build on: `EndpointMatrixTest` requires a literal row per named route and `access:` on every route, iterating all of `Route::getRoutes()` minus `EndpointMatrix::ignored()`/`ignoredPrefixes()`. API routes are named `api.<capability>` and would immediately fail it. Decision: keep one definition of "application route" and extend rather than exempt blindly.

1. **`tests/Support/ApiParity.php` + `tests/Feature/Api/ApiParityTest.php` (the tripwire).** Enumerate every web route name from `EndpointMatrix::all()` (already complete by construction, enforced by the existing test). Each must be either (a) in some capability's `covers()` or (b) in `ApiParity::excluded()` = `route name => reason` (mirrors `EndpointMatrix::ignored()` "every entry needs a reason"). A developer who adds `routes/web/foo.php` is already forced to add an EndpointMatrix row; this test then forces the second decision (capability or written exclusion). Also fails on stale exclusions and on a capability whose `covers()` names a non-existent route. Exclusions for whole modules by prefix are NOT allowed except the settings/auth set, to avoid a silent "ignore the new module" hole.
2. **Registry integrity test:** every capability has exactly one REST route, one MCP tool, a scope, an `inputSchema` that the converter can produce, a description in the 3 locales only if the tool text is localised (decision: English only for tool text; note the manual still needs 3 languages for the settings UI).
3. **`EndpointMatrixTest` changes:** treat `api.*`, `oauth.*`, `mcp*`, `well-known.*` routes as handled by their own matrix: add `EndpointMatrix::ignoredPrefixes()` entries for them with reasons pointing to `ApiMatrix`, and a test that every such route is covered by `ApiMatrix` or the OAuth matrix. OAuth/discovery routes that are public by design (`/.well-known/*`, `/oauth/token`) get explicit literal rows and `access:public` (routes need names and an `access:` rule so the existing "declares an access rule" test passes without exemptions).
4. **`tests/Support/ApiMatrix/*.php`** (literal, hand-written like the existing rows): per capability, expected status per role (the same seven from `tests/Support/Roles.php`) using a token that holds ALL scopes, proving the live-grant intersection (child with no finance grant gets 403 even with `finance:read`). Plus derived universal invariants (safe to derive because they hold for every capability): no token -> 401; token missing the scope -> 403; revoked token -> 401; revoked `api_grant` -> 401; expired -> 401; `finance:*`/`health:*` absent from tokens by default.
5. **Leak suites:** the repo already has `tests/Support/MedicalPrivacy`, `FinancePrivacy.php`, `WishlistPrivacy.php`, `Feature/Health/MedicalLeakSuiteTest.php`. Re-run those suites with an API actor so "API output == UI output for the same user" is tested for the privacy-critical modules (finance account visibility, medical subject visibility, wishlist reservation hidden from recipient, personal tasks).
6. **Arch tests (new `tests/Unit/Arch/ApiArchTest.php`):** `App\Api\Capabilities` must not use `Illuminate\Http\Request`, `Inertia`, `Illuminate\Support\Facades\Session`, `Auth`, or raw `DB` facade; must not call `::query()`/`::create` on models directly (static scan like `secCode()` in `SecurityArchTest.php`); every Capability subclass declares module and level; no file under `app/Api`, `app/Mcp` references `ANTHROPIC/OPENAI` env; sessionless group does not contain `StartSession`.
7. **MCP protocol test:** feature tests that post `initialize`, `notifications/initialized`, `tools/list`, `tools/call` with fixture tokens; assert `tools/list` omits unscoped tools, annotations (`readOnlyHint` iff level view), and that invalid arguments yield a JSON-RPC error without touching the handler.
8. **Docs gate:** extend the existing "user documentation (mandatory)" checklist: a plan that touches routes must list the capability/exclusion decision. The parity test is the machine check; the plan template line is the human reminder.

## 7. nginx / Cloudflare / edge implications

Path of a request today: browser -> Cloudflare (proxied) -> Hetzner firewall (443 from Cloudflare only) -> `edge-edge-1` (SNI passthrough, PROXY protocol) -> stack nginx (`docker/nginx/templates/default.conf.template`) -> php-fpm `app:9000`. The edge is TCP passthrough, so it needs NO change for `/api`, `/mcp`, `/.well-known/*` (same hostname, same SNI). Changes are in the stack nginx and Cloudflare.

| Concern | Finding | Action |
|---|---|---|
| `/.well-known/*` reaches PHP | `laravel-locations.conf`: `location ~ /\.(?!well-known) { deny all; }` already allows `/.well-known`; `location /` try_files falls to `index.php` | Fine, provided no real `public/.well-known` directory shadows it. Routes needed: `/.well-known/oauth-authorization-server`, `/.well-known/oauth-protected-resource` and the path-suffixed `/.well-known/oauth-protected-resource/mcp` (RFC 9728 / MCP spec), optionally `/.well-known/openid-configuration`. Serve JSON with `Access-Control-Allow-Origin: *` and `Cache-Control: public, max-age=300` (an explicit exception in `NoStoreDynamicResponses`, like its existing image-route allowlist). Issuer = `APP_URL` (nginx pins `HTTP_X_FORWARDED_*`, trustProxies is configured, so URL generation is correct). |
| Streaming | `fastcgi_buffering` default is on, php-fpm has only 4 children, Cloudflare closes idle proxied connections around 100 s | Do NOT implement SSE. Streamable HTTP permits a server to answer each POST with a single `application/json` response and to return 405 for `GET /mcp`. Stateless: no `Mcp-Session-Id`. This keeps the app inside `pm.max_children = 4` and needs no `fastcgi_buffering off` location. Revisit only if a tool needs progress events (none planned). |
| Authorization header | nginx forwards `Authorization` to php-fpm as `HTTP_AUTHORIZATION` (the pinned params only override forwarded-* headers) | Verify with a staging smoke test; no change expected. |
| Body limits | Default `client_max_body_size 1m`; per-route upload locations exist | JSON API fits in 1m. If an upload capability is added later, add an `/api/v1/...` location next to the existing ones (pinned SCRIPT_NAME via `fastcgi-app.conf`). Deferred in v1.2. |
| Access logs | `/s/` location sets `access_log off` because the path is the credential. Bearer tokens travel in a header, so normal logging is safe, but OAuth `GET /oauth/authorize?...` carries `state`, `code_challenge` (not secret) and the callback carries `code` only at the client | No log change. Do make sure no endpoint accepts tokens in the query string (arch test: no `access_token` query param support). |
| Security headers | `security-headers.conf` CSP/`X-Frame-Options` apply to HTML; harmless on JSON. The OAuth consent page is an Inertia page and must stay frameable-denied (good: anti-clickjacking for the consent screen) | Keep as is. Staging `noindex` header already applies. |
| Cloudflare (dashboard only; the token in `/opt/mail/secrets/cloudflare.ini` is DNS-only) | Bot Fight Mode / WAF managed challenge can block ChatGPT/Claude connector servers calling `/mcp`, `/oauth/token`, `/.well-known/*` (LOW: depends on account config; verify empirically in phase 3) | Add a WAF custom rule that skips challenges for those paths (and ideally only for them), cache bypass for `/api/*`, `/mcp`, `/oauth/*`. Do not put Cloudflare Access in front of them (the connectors cannot pass it). Owner must do this in the dashboard; list it as a manual ops step. |
| Rate limiting at the edge | Hetzner firewall admits only Cloudflare IPs, nginx restores `CF-Connecting-IP` | App-level throttles use token id for authed routes, IP for `/oauth/token` and discovery. |
| TLS/cert | The stack has its own Let's Encrypt cert for `APP_DOMAIN` | No new cert or hostname. |
| Staging vs prod | Staging (`develop`) and prod (`main`) are separate stacks with separate keys | Register OAuth clients per environment; ChatGPT/Claude connector config points at staging first. Passport keys and `oauth_clients` are per environment. `docs/ops/server.md` must gain a runbook section (key rotation, client list, WAF rule). |

## 8. Data flow changes

- **Manual token (phase 1):** user opens Settings > API access (session, `access:recent` for sensitive scopes) -> chooses name, lifetime, scopes (health/finance unchecked) -> server drops scopes the user's live grants do not allow -> `createToken` + `api_grants` row + `ApiTokenCreated` audit row in one transaction -> JWT shown once.
- **API call:** Bearer JWT -> `auth:api` (signature, revoked, disabled user) -> grant active -> throttle -> capability route -> runner: token scope, live `AccessGate`, validate, audit (before), handler -> Query/Service(User) -> Resource -> JSON no-store.
- **OAuth (phase 2):** client -> `/.well-known/oauth-protected-resource/mcp` -> `/.well-known/oauth-authorization-server` -> redirect to `/oauth/authorize` (web group: session, login if needed, `access:authenticated` + re-auth for sensitive scopes) -> Inertia consent page lists requested scopes, health/finance as opt-in toggles -> approve writes `api_grants` + audit -> code to the registered redirect URI -> `POST /oauth/token` (sessionless, PKCE S256 verified, rotating refresh) -> `/mcp` calls as above.
- **Permission change in the UI:** `PermissionService::save` already calls `AccessGate::forget`; no token work needed because tokens carry no levels. Add a listener only to prune scopes in `api_grants` for cosmetics (UI honesty), not for enforcement.

## 9. Patterns to follow

- **Registry-first**: add a capability first, REST + MCP + OpenAPI follow. No hand-written API routes.
- **Intersect, never trust**: effective right = scope AND grant AND live level, recomputed per request.
- **Fail closed everywhere**: unbound API route -> 403; audit write failure -> request fails (same as `RequireAccess`); unknown scope -> deny.
- **Content-free audit**: ids, names, capability names; reuse `AuditLogger` allowlists; never arguments.
- **Sessionless by construction**, enforced by tests, as for `/s/`.

## 10. Anti-patterns to avoid

| Anti-pattern | Why bad | Instead |
|---|---|---|
| Calling web controllers or reusing `FormRequest`+redirect from API | Inertia/redirect/session coupling, 419/302 behaviours | Reuse services/Query classes; share rule arrays |
| Putting module levels or "admin" into the JWT | Stale after permission changes; admin never implies module access here | Scope only; levels from `AccessGate` live |
| Hand-written `routes/api.php` per endpoint plus separate MCP tool classes | Guaranteed drift (the stated standing-rule risk) | Registry generates both |
| Stock Passport routes in the `web` group | Hit the fail-closed 403, need CSRF/session, no matrix rows | `Passport::ignoreRoutes()`, own routes with names and `access:` rules |
| Public dynamic client registration in production | Anyone can mint clients; conflicts with locked per-platform clients | Pre-register clients, `registration: false`, exact redirect URIs |
| SSE / long-lived connections | php-fpm 4 children, Cloudflare timeouts | Stateless JSON POST, 405 on GET |
| Passport default 1 year access token | Long-lived bearer with health/finance scope | 1 h access + rotating refresh; PAT max-lifetime with expiry reminder |
| Letting the health/finance scope ride the session `SensitiveGate` | Does not exist for bearer calls | Consent-time re-auth + opt-in scope + lower throttle + audit |
| Exposing share-link creation, AI runs, admin ops to agents by default | Secret creation, quota burn, privilege | Explicit exclusions in `ApiParity::excluded()` with reasons |

## 11. Scalability / load (family scale)

| Concern | Now (about 10 users) | Larger |
|---|---|---|
| fpm capacity | 4 children shared with the UI; an agent looping `tools/call` can starve the UI | Per-token throttle (e.g. 60/min, health/finance 20/min); cap page sizes (max 100); no SSE |
| Audit volume | Every call writes a row | Page the audit UI; the existing prune policy must cover `ApiCall` rows (check `AuditQuery`/retention when implementing) |
| Token tables | tiny | Schedule `passport:purge` hourly in `routes/console.php` |

## 12. Suggested build order (three phases)

### Phase 1: REST API + tokens (foundation first, riskiest data last)

1. **Skeleton and tripwire.** `Capability`, `CapabilityRegistry`, `CapabilityRunner`, `RulesToJsonSchema`, `ApiParity` with the FULL initial exclusion list classifying all existing routes (mechanical but large: ~251 routes in 61 files; do it before any capability so later work is guided by red tests). Arch test and parity test land first.
2. **Auth core.** Install Passport (migrations, keys via env, `Passport::ignoreRoutes()`, explicit lifetimes, `api` guard), scope vocabulary derived from `Module`, `api_grants` migration, middleware group + `bootstrap/app.php` wiring (`then:` like `shared-link`), JSON error shape, `api` throttle, new `AuditEvent`s, disabled-user and password-reset revocation listeners, shared audit helper extracted from `RequireAccess`. Ship ONE read capability (`todo.tasks.list`) end to end with the ApiMatrix harness and the sessionless test.
3. **Modules in rising sensitivity:** Todo (extract `TaskListQuery`) -> Shopping -> Recipes -> Wishlist (reservation privacy via `ViewerContext`) -> Finance (scope opt-in, leak suite as API actor) -> Health (opt-in, per-person visibility, document text/metadata only). Each module = capabilities + ApiMatrix rows + leak-suite hook + parity classification.
4. **Settings UI:** Settings > API access (create/list/revoke personal tokens, scope toggles with sensitive opt-in, last used), route file `routes/web/settings-api-access.php`, EndpointMatrix row file, manual topic + help tips in en/sk/pl (mandatory per `CLAUDE.md`), `passport:purge` schedule.

Dependencies: 1 before everything; 2 before 3; 4 can run parallel to the later modules of 3 but must precede phase 2.

### Phase 2: MCP + OAuth

1. **Spike (first, timeboxed):** laravel/mcp can serve registry-generated tools and runs stateless over POST with a bearer guard; names of its routes; whether `Mcp::oauthRoutes` is usable with `registration: false`. Decide package vs hand-written JSON-RPC controller.
2. **OAuth server:** `routes/oauth.php` (authorize, approve, deny, token), Inertia consent page with scope narrowing and sensitive opt-in (+ `access:recent` + 2FA policy), PKCE S256 only, rotating refresh, `api_grants` writes, `oauth_clients` seeding command per environment (clients: chatgpt, claude, inspector for dev), discovery routes, matrix rows, "Connected apps" section on the settings page, manual and help tips.
3. **MCP endpoint:** `/mcp` with `initialize`, `notifications/initialized`, `tools/list` (filtered by effective scopes), `tools/call` -> runner; annotations from capability metadata; 401 with `WWW-Authenticate: Bearer resource_metadata="..."`; GET returns 405; MCP feature tests, MCP Inspector manual check.
4. **Edge/ops:** nginx tweaks (if any after the staging smoke test), Cloudflare WAF skip rule, `docs/ops/server.md` runbook, staging deploy.

### Phase 3: Acceptance + docs

1. Real-phone acceptance on staging: ChatGPT (iPhone) connector first, then Claude; Gemini only if an eligible account exists. Record per client: how it registers the client (pre-registered vs dynamic vs Client ID Metadata Document, MCP spec 2026-07-28 prefers CIMD), redirect URIs it actually uses, tool-name constraints, whether it tolerates 405 on `GET /mcp`, and refresh behaviour. Expect to adjust the client list and tool naming here.
2. Documentation: manual topics (3 languages), generated OpenAPI + `docs/api.md` from the registry, ops runbook, a "how to add a capability" developer note and a line in the plan template and `CLAUDE.md` making the parity test the standing-rule gate.
3. Security pass: token expiry/revocation proofs, audit review for content leakage, throttle tuning, `passport:purge` verified, production rollout through PR to `main` with prod-specific keys and clients.

## 13. Research flags for the roadmap

| Phase / item | Flag |
|---|---|
| P2 laravel/mcp tool generation from a registry, instance tools, route names, session storage | Needs a spike (MEDIUM docs, unverified in code) |
| P2 consent-time scope narrowing with Passport (stock approve grants requested scopes as-is) | Needs a spike: custom approve controller vs storing the override in `api_grants` and intersecting at request time (recommended, simpler) |
| P2/P3 how ChatGPT and Claude register and authenticate (pre-registered client vs DCR vs CIMD) with dynamic registration disabled | LOW confidence; verify against current ChatGPT/Claude connector docs and on a real device; may force enabling throttled DCR for a specific client |
| P3 Cloudflare bot/WAF behaviour toward connector traffic | LOW; empirical |
| P1 Passport 13 specifics (`ignoreRoutes`, personal client with `install:api`, JWT revocation check cost) | MEDIUM; confirm at install |
| P1 Query extraction for Todo and Wishlist | Standard refactor; unlikely to need research, needs careful regression tests |
| Product decisions to put to the owner | May child accounts create tokens? Are health document files in scope or text/metadata only? Are share-link creation and AI runs excluded (recommended yes)? Maximum PAT lifetime? |

## Sources

- Repository: `bootstrap/app.php`, `routes/web.php`, `routes/shared-link.php`, `app/Access/*`, `app/Http/Middleware/RequireAccess.php`, `EnsureRouteDeclaresAccess.php`, `NoStoreDynamicResponses.php`, `app/Security/SensitiveGate.php`, `app/Audit/*`, `app/Http/Controllers/Todo/TaskController.php`, `tests/Feature/Access/EndpointMatrixTest.php`, `tests/Support/EndpointMatrix.php`, `tests/Support/Roles.php`, `tests/Unit/Arch/*`, `docker/nginx/templates/default.conf.template`, `docker/nginx/snippets/*`, `docker/app/php-fpm-prod.conf`, `composer.json` (HIGH).
- https://laravel.com/docs/13.x/mcp : `Mcp::web`, middleware, annotations, SSE via generators, `Mcp::oauthRoutes(registration: false)`, Passport vs Sanctum, `mcp:use` scope, public DCR warning (HIGH for what the docs state).
- https://laravel.com/docs/13.x/passport : `install:api --passport`, PKCE, scopes, personal tokens, `authorizationView`, token lifetimes (default 1 year), models, `passport:purge`, JWT keys via env (HIGH; page partly truncated, `ignoreRoutes` not seen, MEDIUM).
- MCP specification 2026-07-28 authorization/client-registration (Client ID Metadata Documents) as referenced from the Laravel MCP docs (MEDIUM, not read directly).
