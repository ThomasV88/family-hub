# Technology Stack: v1.2 REST API + remote MCP server

**Project:** Family Hub (subsequent milestone v1.2)
**Researched:** 2026-12-03
**Scope:** only NEW additions. Existing: Laravel 13.17, PHP 8.3+/8.4, Fortify, Socialite, Inertia, Postgres, DB queue, custom permission layer, audit log.

## Recommended Stack

### New Composer packages (only two)

| Package | Version | Purpose | Why |
|---|---|---|---|
| `laravel/mcp` | `^1.3` (v1.3.0, 2026-11-23) | MCP server: Streamable HTTP route, tools, JSON Schema, annotations, OAuth discovery routes | First-party. Requires `illuminate/support ^12.41.1\|^13.0`, PHP ^8.2, so Laravel 13 OK (Packagist, HIGH). Gives `Mcp::web('/mcp', Server::class)`, tool annotations as attributes (`#[IsReadOnly]`, `#[IsDestructive]`, `#[IsIdempotent]`, `#[IsOpenWorld]`), `AddWwwAuthenticateHeader` middleware, and `Mcp::oauthRoutes()` (laravel.com/docs/mcp, source of v1.3.0, HIGH). |
| `laravel/passport` | `^13.12` (v13.12.0, 2026-11-12) | OAuth 2.1-style authorization server (Authorization Code + PKCE S256, refresh tokens) | Requires `illuminate/support ^12.0\|^13.0`, `league/oauth2-server ^9.2`, so Laravel 13 OK (HIGH). It is the only auth server `laravel/mcp` integrates with: DCR controller calls Passport's `ClientRepository`, metadata routes point at `passport.token` and `passport.authorizations.authorize`. |

Transitive (do not require directly): `league/oauth2-server` 9.5.0 and `lcobucci/jwt` 5.7.0 (needs PHP 8.4 for 5.7; 5.6.x covers 8.2/8.3). Confirm the Docker image PHP version, composer will resolve it.

### What `laravel/mcp` + Passport give you out of the box (verified in v1.3.0 source)

- `GET /.well-known/oauth-protected-resource[/{path}]` (RFC 9728): `resource`, `authorization_servers`, `scopes_supported`.
- `GET /.well-known/oauth-authorization-server[/{path}]` (RFC 8414): `code_challenge_methods_supported: ["S256"]`, `grant_types_supported: [authorization_code, refresh_token]`, `registration_endpoint`, `token_endpoint_auth_methods_supported: [none, client_secret_basic, client_secret_post]`.
- `POST /oauth/register` (RFC 7591 DCR): creates a public Passport authorization-code client, validates `redirect_uris` (max 10), allowlist via `config/mcp.php` `redirect_domains`. Default is `'*'`, so tighten it.
- `401` + `WWW-Authenticate: Bearer realm="mcp", resource_metadata="..."` on unauthenticated MCP calls.
- Docs recommend rate limiting DCR (`Route::middleware('throttle:10,1')->group(fn () => Mcp::oauthRoutes())`).

### Access token format: keep Passport's JWT (do NOT hand-roll, do NOT switch to opaque)

Passport access tokens are signed JWTs, but Passport's `AccessTokenRepository::isAccessTokenRevoked()` checks `oauth_access_tokens.revoked` on every request (verified in v13.12.0 source). So you get JWT format with server-side revocation, which resolves the "JWT vs revocation" concern: revoke = flip a DB row, effective immediately. Refresh tokens are persisted in `oauth_refresh_tokens` and league's refresh grant revokes the old one on use (rotation; Claude's docs require rotation for public clients). Set short access TTL (`Passport::tokensExpireIn(now()->addHour())`; Passport default is 1 year, so this MUST be changed) and refresh TTL (e.g. 30 days).

Consequence: no direct `lcobucci/jwt` or `firebase/php-jwt` dependency needed. Do not add either.

### Rate limiting and audit (no new packages)

| Concern | Approach |
|---|---|
| API and MCP throttling | Laravel `RateLimiter::for('api-token', fn ($r) => Limit::perMinute(N)->by($r->user('api')?->token()?->id ?? $r->ip()))`; apply `throttle:api-token` to `/api` group and `Mcp::web(...)->middleware(['auth:api','throttle:mcp'])`. Key by token id, not IP (all ChatGPT/Claude traffic comes from shared egress ranges). Claude egress is `160.79.104.0/21`. |
| DCR / token endpoint throttling | `throttle` group around `Mcp::oauthRoutes()` and Passport token route. Cache driver: DB or file (no Redis in this stack); fine at family scale. |
| Audit | Reuse existing audit log. Add a middleware (or tool-call wrapper in the MCP base Tool class) recording token id, OAuth client id, user, scope used, tool/endpoint, outcome. Also log consent grants and revocations (Passport events `AccessTokenCreated`, `RefreshTokenCreated`, token revoke). |
| Per-module enforcement | Reuse existing policy layer; token scope is an additional AND-gate on top of user permission (effective = user permission AND token scope). |

## Integration points with the existing app

- Add `api` guard (`driver: passport`, provider users) in `config/auth.php`; `User` implements `Laravel\Passport\Contracts\OAuthenticatable` and uses `HasApiTokens`.
- Authorization consent screen: Passport `authorizationView` renders an Inertia/Vue page (reuse Fortify login session; the redirect to `/login` then back works because `/oauth/authorize` is a `web` + `auth` route). The consent page is where health and finance scopes are shown off by default with explicit opt-in checkboxes.
- Passport migrations use the same Postgres; add pruning (`passport:purge`) to the existing `scheduler` service.
- Run `passport:keys` once per environment; store keys on a persistent volume or as env (`PASSPORT_PRIVATE_KEY`/`PASSPORT_PUBLIC_KEY`). Staging and prod get separate keys.
- nginx: `/.well-known/oauth-*`, `/oauth/*`, `/mcp`, `/api` must reach `app`; disable proxy buffering on `/mcp` if SSE streaming is used; allow POST with `Accept: application/json, text/event-stream`. Cloudflare WAF/bot rules must not block Anthropic (`160.79.104.0/21`) or OpenAI egress on these paths (Claude docs say discovery requests share that range).
- Disable the CSRF check on `/oauth/register` and token endpoint is already handled by Passport/laravel/mcp routes; verify in tests.

## Key gaps and decisions for the roadmap (important)

1. **Custom per-module scopes are NOT supported by `laravel/mcp`'s OAuth layer.** Docs: "custom scopes aren't currently supported as OAuth is primarily used as a translation layer"; it advertises and grants only `mcp:use`; the DCR controller grants only that scope to new clients (source, HIGH). The locked requirement (module + read/write scopes, health/finance opt-in) therefore needs custom work: register Passport scopes via `Passport::tokensCan([...])` (Passport supports this, HIGH), override `scopes_supported` in the metadata (bind/extend `Registrar` metadata or serve own `.well-known` routes: `laravel/mcp` skips its own route if you define the exact GET route first, verified in `oauthRoutes()`), build a custom consent view that lets the user choose scopes, and enforce scope per tool (`$request->user()->tokenCan('tasks:write')`). Flag: this is the highest-risk phase, needs a spike. MEDIUM confidence that DCR clients can be granted extra scopes without patching; verify.
2. **Resource indicators (RFC 8707) are not honored.** ChatGPT sends `resource` on authorize and token requests and expects it in `aud`; OpenAI says reject tokens with the wrong audience (developers.openai.com/apps-sdk/build/auth, HIGH). Passport sets `aud` = client id (TokenGuard uses `$token['aud']` as client lookup, verified). With a single resource server on one domain this is a low practical risk; do not fight it, but document it, and accept unknown `resource` param silently (league ignores unknown params).
3. **CIMD (Client ID Metadata Documents) not supported by Passport.** OpenAI "prefers" CIMD and Claude uses it only if metadata advertises `client_id_metadata_document_supported` and `none`; otherwise both fall back to DCR, which is supported here. Ship DCR first. CIMD is deferrable.
4. **`authorization_response_iss_parameter_supported` (RFC 9207) not advertised.** OpenAI then uses the per-connector callback `https://chatgpt.com/connector/oauth/{callback_id}`, which varies per connector, so the redirect allowlist must accept `https://chatgpt.com/connector/oauth/*` (DCR path validates domains via `redirect_domains`; set to `https://chatgpt.com`, `https://claude.ai`, `https://claude.com`, plus loopback for Claude Code). Optionally add the iss parameter later for the stable redirect URI.
5. **`resource` in protected-resource metadata must equal the MCP URL exactly** (Claude requirement). `laravel/mcp` emits `url('/'.$path)`; serve MCP at `/mcp` and check the nested well-known route output. Set `APP_URL` and trusted proxies correctly behind edge/Cloudflare or issuer/URLs will be `http://`.
6. Claude enforces: 401 (not 200) to start auth; first entry of `authorization_servers` only; token endpoint accepts `application/x-www-form-urlencoded`; discovery/registration/token respond in <10 s, refresh <30 s; invalid refresh returns `invalid_grant`; rotate refresh tokens; hosted callback `https://claude.ai/api/mcp/auth_callback` (may move to claude.com, allow both); Claude Code loopback on any port for `localhost` and `127.0.0.1`. (claude.com/docs/connectors/building/authentication, HIGH.)

## Alternatives Considered

| Category | Recommended | Alternative | Why Not |
|---|---|---|---|
| MCP server | `laravel/mcp` | `php-mcp/server`, `mcp/sdk` (official PHP SDK), hand-rolled JSON-RPC | First-party, Laravel 13 compatible, tool attributes, tests helpers, OAuth routes. Others add a second integration layer. Not evaluated in depth (LOW on their current state). |
| OAuth server | Passport 13 | Sanctum tokens only | Sanctum has no OAuth flow, no DCR, no PKCE; ChatGPT and Claude require OAuth. Fine for a manual "personal API token" REST fallback but not for connectors. |
| OAuth server | Passport 13 | `league/oauth2-server` directly | Passport is the Laravel wrapper over exactly this; direct use means re-writing grants, repositories, consent, key handling, with no laravel/mcp integration. |
| OAuth server | Passport 13 | Hand-rolled | Security-critical (PKCE, rotation, code replay). No. |
| Token format | Passport JWT + DB revocation check | Opaque tokens (Sanctum-style hash lookup) | Opaque is simpler for revocation, but Passport already does the DB check, so JWT costs nothing extra and keeps standard `aud`/`exp`/`scope` claims. |
| JWT lib | (transitive lcobucci) | `firebase/php-jwt` | Not needed; Passport depends on lcobucci/jwt via league. |
| Rate limiting | Laravel RateLimiter | `spatie/laravel-rate-limited-job-middleware`, Redis limiters | Built-in is sufficient; no Redis in stack. |

## Installation

```bash
composer require laravel/passport:^13.12 laravel/mcp:^1.3
php artisan install:api --passport     # migrations + keys; review before running (creates routes/api.php)
php artisan vendor:publish --tag=ai-routes   # routes/ai.php for Mcp::web / Mcp::oauthRoutes (verify tag name in docs)
php artisan vendor:publish --tag=mcp-views   # authorization view (verify tag; we replace it with our Inertia consent page)
```

## What NOT to add

- `lcobucci/jwt` / `firebase/php-jwt` directly: Passport already signs/verifies.
- Sanctum as the connector auth: wrong tool (no OAuth).
- Redis for rate limiting or tokens.
- `laravel/mcp` client features (`Mcp::registerClient`, `oAuthRoutesFor`): outbound MCP, not needed.
- Passport grants not needed: password, implicit, client_credentials (Claude explicitly does not support client_credentials), device flow (DCR controller already disables it). Consider `Passport::enablePasswordGrant()` never called; do not enable personal access tokens for health/finance scopes.
- MCP resources/prompts/skills in v1.2 unless required: tools only (initialize, tools/list, tools/call are what the requirement lists).
- Any custom RSA/JWT crypto code.

## Sources

- laravel/mcp docs (13.x): https://laravel.com/docs/mcp (HIGH): auth, `Mcp::oauthRoutes`, Sanctum vs Passport, scopes limitation, rate limiting DCR, annotations.
- laravel/passport docs (13.x): https://laravel.com/docs/passport (HIGH; the page was only read to ~85%, rotation and metadata not confirmed there).
- Packagist metadata, fetched 2026-12-03: laravel/mcp v1.3.0, laravel/passport v13.12.0, league/oauth2-server 9.5.0, lcobucci/jwt 5.7.0 (HIGH).
- Source read: laravel/mcp v1.3.0 (`Server/Registrar.php`, `OAuthRegisterController.php`, `config/mcp.php`) and laravel/passport v13.12.0 (`Bridge/AccessTokenRepository.php`, `Guards/TokenGuard.php`) from GitHub tarballs (HIGH).
- OpenAI Apps SDK auth: https://developers.openai.com/apps-sdk/build/auth (HIGH for ChatGPT requirements: RFC 9728 metadata, 401 + `WWW-Authenticate`, RFC 8414, S256 advertised, CIMD preferred / DCR, `resource` to `aud`, redirect URIs).
- Claude connector authentication: https://claude.com/docs/connectors/building/authentication.md (HIGH for Claude requirements listed above).
- Not verified: league/oauth2-server refresh rotation behaviour from its own docs (known behaviour, MEDIUM); Gemini connector requirements (not researched, out of scope per milestone).
