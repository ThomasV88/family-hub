# Phase 18: MCP server + OAuth (issue #30) - Research

**Researched:** 2026-12-04
**Domain:** laravel/mcp 1.3 + Passport 13 (league/oauth2-server 9.5) as an OAuth 2.1 authorization server and remote MCP server inside the existing Laravel 13 app
**Confidence:** MEDIUM-HIGH (spikes 1, 2, 4 run for real in a throwaway copy; connector requirements from official docs; ChatGPT iPhone behaviour not testable here)

Evidence tags used below: **[RUN]** executed in the scratch copy (`docker compose -p fh18r`, torn down with `down -v`, working tree untouched), **[SRC]** read in installed vendor source, **[DOC]** official documentation (URL cited), **[ASSUMED]** not verified. Scratch code is kept at `/tmp/claude-1000/-home-voslar-projects-family-hub/bf22bec9-60e4-422e-9e8c-ec4e2bbe5395/scratchpad/keep/` (CapabilityTool, FamilyHubServer, RotatingRefreshRepo, SpikeApprove, three spike tests) as reference, not as production code.

<user_constraints>
## User Constraints (from 18-CONTEXT.md, verbatim)

### Locked Decisions
- Hosted inside the existing Laravel app on the same domain (`/oauth/*`, `/.well-known/*`, `/mcp`), no new container. Packages decided in research: `laravel/mcp ^1.3` and the already installed `laravel/passport ^13.12` (routes disabled with `Passport::ignoreRoutes()` in phase 17; our own named, access-ruled routes in `routes/oauth.php`).
- MCP tools are generated from `CapabilityRegistry` (one registry, REST + MCP). `tools/list` is filtered by the token's effective scopes AND the holder's live levels (health/finance tools invisible unless granted); tool names `module_verb_object` (<= 64 chars), static descriptions (snapshot test), annotations from capability metadata (`readOnlyHint`, `destructiveHint`), input and output JSON Schema from the registry rules, `structuredContent` plus a text copy, hard size caps and cursor pagination as in the REST layer, actionable `isError` results. Calls go through the same `CapabilityRunner` (scope, live level, validation, audit before handler, throttles, kill switch). File-returning capabilities must NOT return base64 or URLs over MCP unless the research finds a safe MCP-native way; default: expose metadata and extracted text only and keep binary files REST-only (document it).
- `/mcp` is stateless: POST JSON only, 405 on GET, no SSE (php-fpm has 4 children; Cloudflare idle timeouts). Origin validation. 401 with `WWW-Authenticate: Bearer resource_metadata=...` when unauthenticated (Claude requires a real 401). Sessionless middleware group like `api` (no session, cookie, CSRF, Inertia).
- OAuth: authorization-code + PKCE (S256 only), `state` required, exact-match redirect URIs, allowlist for ChatGPT (`https://chatgpt.com/connector/oauth/*` and the stable `https://chatgpt.com/connector_platform_oauth_redirect`), Claude (`https://claude.ai/api/mcp/auth_callback` and the claude.com variant) and loopback with any port (Claude Code); unknown clients get an error page on our own domain. Access tokens ~60 min in prod and ~2 min on staging (to force refresh during acceptance), refresh tokens rotating with reuse detection and a short grace window for retried refreshes, `invalid_grant` on a dead refresh token, token endpoint form-encoded, discovery/registration/token answers well under 10 s. Registration strategy (pre-registered clients vs DCR vs CIMD) is decided by a timeboxed spike; fallback is DCR restricted to the platform callback allowlist, rate limited and capped. RFC 8707 `resource` is accepted and ignored/handled as Passport allows; `aud`/resource must equal the MCP URL exactly in the protected-resource metadata; `APP_URL`/trusted proxies set so issuer URLs are https.
- Consent screen (Inertia, after Fortify login incl. Google and TOTP): per-module read/write toggles (scope vocabulary from phase 17: `<module>:read|write`, `health:documents`, `delete`), health and finance UNTICKED and separate, shows the client name from OUR registry and the redirect host, requires recent re-authentication for sensitive scopes, `frame-ancestors 'none'`, e-mail to the member on every grant. Consent is stored per (user, client, scope set) in `api_grants`. Passport's single `mcp:use` scope gap is bridged by our own consent narrowing stored in `api_grants` and intersected at request time (research recommendation).
- WHO MAY CONNECT (owner decision 2026-12-04): any member who has the NEW per-member permission "API access" granted by the family admin in the permissions matrix; the admin always has it; default off (the Parent preset does NOT get it automatically unless the admin grants it; decide the default for presets in planning and document it). Child accounts without sign-in can never connect. This permission gates the consent screen and the connected-apps page; the holder of an OAuth grant is the signed-in member and inherits that member's LIVE per-module levels. Phase 17's manual token creation stays admin-only.
- Connected apps: list per member (client, scopes, created, last used) in Settings with immediate revocation; admin can see and revoke everyone's and has the "disconnect all assistants" action (wire TOK-05 fully here: revoke all OAuth grants too); the kill switch from phase 17 also blocks OAuth calls.
- Ops: no new container; Cloudflare WAF skip rule for `/mcp`, `/oauth/*`, `/.well-known/*` is an OWNER ACTION in the Cloudflare dashboard (the DNS API token cannot do it) - document it in docs/ops/server.md and the SUMMARY; no Cloudflare Access in front of those paths; nginx: `/.well-known/*` reaches PHP, `/mcp` and `/oauth/*` no access log of query strings/tokens, short caching for metadata, security headers consistent with the `/s/` and `/api/` locations; the service worker never touches `/api`, `/mcp`, `/oauth`, `/.well-known`; Passport keys already provisioned on staging (secrets/passport), production keys are an owner action in phase 19. Run the OAuth test suite also with cached routes/config (scripts/verify-api-cached.sh pattern).
- Pin `laravel/mcp` and `laravel/passport` versions; re-check upstream issues #112 (empty `redirect_uris`), #92 (scope lost under `route:cache`), PR #87 (redirect allowlist) and Passport DCR behaviour during the spike. If laravel/mcp cannot host registry-generated tool instances, fallback chain: artisan-generated tool classes gated by a parity test, then a hand-written JSON-RPC controller (~300 lines) implementing initialize / notifications/initialized / tools/list / tools/call with protocol-version negotiation.
- Tests: automated full-flow Pest suite (discovery, 401 header, authorize with PKCE, consent, token, refresh rotation + reuse, revoke, tools/list filtering by scope and by holder level, tools/call through the runner, audit rows, kill switch, redirect-URI evil variants, DCR limits), a `tools/list` snapshot test, parity extended (every capability has a tool or an explicit MCP exclusion with a reason, e.g. binary-file capabilities), role x scope x module matrix applied to MCP calls, sessionless/no-cookie proofs, log scan for tokens/codes; Vitest for the consent page and connected-apps UI with axe in en/sk/pl; manual + help in en/sk/pl for the connected-apps page and consent (SK/PL drafts for native review); EndpointMatrix rows for every named route.
- Project rules: GSD, CLAUDE.md user documentation rule, `Refs #30` in commits (the milestone's last commit carries `Fixes #30`), docker tests with unique compose project names and `down -v`, no deploy to production in this phase; staging deploy via push of main to develop is allowed (owner agreed: staging yes, production only in phase 19 on the owner's word).

### Claude's Discretion
- Tool-count budget (research suggests ~40-60 total, ~15-25 visible to a default token, LOW confidence heuristic): decide which of the 175 capabilities become MCP tools by default vs. REST-only (e.g. batch/review/file-heavy ones), document the choice and keep a parity test; exact consent screen layout; discovery route names; client registry table design.

### Deferred Ideas (OUT OF SCOPE)
Real-device acceptance, prompt-injection red team, log scan sign-off, production rollout and keys, data-protection note (phase 19); MCP Apps/UI resources, prompts/resources primitives, CIMD, per-person health token restriction.
</user_constraints>

<phase_requirements>
## Phase Requirements

| ID | Research support |
|----|------------------|
| OAUTH-01..05 | Spike 2 and 3: own authorize/approve/deny/token/metadata/DCR routes over Passport + league; consent narrowing; rotation + reuse detection; client registry; edge facts |
| MCP-01..04 | Spike 1 and 5: laravel/mcp hosts registry-generated tool instances (proven); transport, auth, filtering, parity, tool budget |
| OPS-01 | Spike 4: nginx, Cloudflare Bot Fight Mode finding, service worker, staging steps |
</phase_requirements>

## Summary

**laravel/mcp 1.3.0 can host registry-generated tool instances without any patching**, so the fallback chain (artisan-generated classes, hand-written JSON-RPC controller) is not needed. Proven end to end [RUN]: a `Server` subclass fills `$this->tools` with `CapabilityTool` instances in `boot()`; each instance implements `shouldRegister()` (called by the package for every `tools/list` and `tools/call`) to hide tools by token scope and live `AccessGate` level; `toArray()` is overridden to emit the JSON Schema from the existing `RuleMapper`; `handle()` calls the existing `CapabilityRunner`. A hidden tool answers `tools/call` with JSON-RPC `-32602 Tool [x] not found` (HTTP 400). Stateless: no session id, no cookie, notification returns 202, GET returns 405 with `Allow: POST`. `route:cache` works. Only `laravel/mcp v1.3.0` and `symfony/yaml v8.1.13` are added to composer.lock; nothing else changes. Do NOT use `Mcp::web()` or `Mcp::oauthRoutes()` for route registration: their routes are unnamed or lack `access:` rules and would fail `EndpointMatrixTest`; register our own named routes and a ~10-line controller that starts the Server.

**Passport 13 works as the authorization server with our own routes**, but four defaults are unsafe or insufficient for this app and were each reproduced [RUN]: (1) the stock `AuthorizationController` **auto-approves without a consent screen** whenever the member already holds an active token for that client with the same requested scopes, (2) league accepts PKCE `plain` and Passport does not disable it, (3) there is **no refresh-token reuse detection** (a replayed old refresh token returns `invalid_grant`, but the descendant token keeps working), (4) `Mcp::oauthRoutes()` DCR accepts any redirect URI by default (`mcp.redirect_domains = ['*']`; `https://evil.example/cb` registered with 201). Every client may request every scope registered with `Passport::tokensCan()` (there is no `scopes` column on `oauth_clients`), so **consent-time narrowing is our own control and needs no patch**: `AuthorizationRequest::setScopes()` before `completeAuthorizationRequest()`, plus a row in `api_grants` intersected at request time. OAuth tokens need a grant lookup by (user, client) because a refresh issues a new access token id every time; the existing `token_id` lookup returned 401 for an OAuth token until a grant existed [RUN].

**Registration: ship DCR restricted by our redirect allowlist, own rate limit, cap and pruning, with a client-registry table that derives the display name from the redirect host (never from the attacker-controlled `client_name`); also keep pre-registered clients possible** (both platforms accept a manually entered client id, so the public registration endpoint can be switched off later). DCR is deprecated in MCP 2026-07-28 but stays available for at least 12 months [DOC]. CIMD stays deferred. A critical, previously unknown edge finding: **Cloudflare Bot Fight Mode cannot be bypassed by a WAF skip rule** [DOC], so the owner action is "check Security > Bots; turn Bot Fight Mode off or add IP Access Allow rules", not only a skip rule.

**Primary recommendation:** Build own named routes (sessionless `oauth` group for metadata/DCR/token, `web` group for authorize/approve/deny, own `mcp` group for `/mcp`) on top of Passport + league and laravel/mcp's Server/Tool classes; add an `api_grants` OAuth row per (user, client); make refresh rotation + reuse detection + grace window a `Bridge\RefreshTokenRepository` subclass; expose 64 of 175 capabilities as tools with an explicit exclusion manifest (binary files, AI runs, import/batch wizards, human-verification steps stay REST-only).

## Architectural Responsibility Map

| Capability | Primary tier | Secondary | Rationale |
|---|---|---|---|
| Discovery metadata, DCR, token endpoint | API / backend (sessionless `oauth` group) | CDN (cache headers) | No session or cookie; Cloudflare must not interfere |
| Authorize, consent, approve/deny | Frontend server (web group + Inertia) | API (Passport/league) | Needs Fortify session, CSRF, re-auth gate |
| Consent narrowing + grant ledger | API / backend | Database | `api_grants` is the authority, intersected on every call |
| Refresh rotation / reuse detection | API / backend (Passport bridge repo) | Database | Must be atomic with token tables |
| `/mcp` JSON-RPC, tool listing and calls | API / backend (`mcp` group) | - | Same runner as REST; scope + live level + audit |
| "API access" permission | API / backend (RequireAccess rule, service) | Browser (matrix toggle) | Server-side enforcement; UI only displays |
| Consent / connected-apps UI | Browser (Inertia/Vue) | Frontend server | Presentation only |
| Service worker bypass | Browser (sw.js) | - | Navigations to `/oauth` must not be answered by the SW |
| WAF / bot rules, TLS | CDN (Cloudflare, owner dashboard) | nginx | Owner action, not code |

## Standard Stack

### Core
| Library | Version | Purpose | Notes |
|---|---|---|---|
| laravel/mcp | `^1.3`, locked v1.3.0 (released 2026-11-23) [RUN: composer require on PHP 8.4 image] | `Server`, `Tool`, JSON-RPC handling, protocol negotiation, stateless transport | Adds only `symfony/yaml v8.1.13`; no existing package changed [RUN] |
| laravel/passport | `^13.12`, locked v13.12.0 (2026-11-12) | OAuth server (auth code + PKCE, refresh, JWT access tokens with DB revocation check) | already installed; `league/oauth2-server 9.5.0` |

Both are first-party Laravel packages already named in the locked decisions and in the milestone STACK.md. `slopcheck` could not be installed in this session (install was blocked), so the audit below relies on provenance (laravel org, Laravel docs, Packagist), not on slopcheck.

### Package Legitimacy Audit

| Package | Registry | Age | Source | slopcheck | Disposition |
|---|---|---|---|---|---|
| laravel/mcp | Packagist | first-party Laravel org, v1.3.0 2026-11-23 | github.com/laravel/mcp | not run (unavailable) | Approved by locked decision; versions confirmed in `composer.lock` [RUN] |
| laravel/passport | Packagist | first-party, 10+ yrs | github.com/laravel/passport | not run | Already installed |

No other package is needed. Do not add JWT, OAuth or JSON-RPC libraries.

### Alternatives considered
| Instead of | Could use | Tradeoff |
|---|---|---|
| `Mcp::web()` route helper | own routes + controller | Chosen: named routes, own middleware, no closures; package helper gives unnamed GET/DELETE routes (names `generated::...`, [RUN]) |
| `Mcp::oauthRoutes()` | own metadata + DCR controllers | Chosen: closure routes without `access:` rules fail the matrix; default `redirect_domains '*'`; no cap/prune |
| Passport stock `AuthorizationController` | own controller | Chosen: stock one auto-approves [RUN] |

**Installation:** `composer require laravel/mcp:^1.3` (already in the scratch lock). After install, pin by committing the lock; re-check on every upgrade with the spike tests as regression guards (same approach as `PassportSpikeTest`).

## Architecture Patterns

### System architecture

```
ChatGPT / Claude servers ----------------------------------------------+
  | 1 POST /mcp (no token)                                              |
  v                                                                     |
Cloudflare (WAF skip + Bot Fight Mode check) -> edge -> nginx (no access_log on /mcp /oauth) -> php-fpm
  |                                                                     |
  | 2 401 + WWW-Authenticate: Bearer resource_metadata=".../.well-known/oauth-protected-resource/mcp"
  | 3 GET /.well-known/oauth-protected-resource[/mcp]   (sessionless 'oauth' group, APP_URL-based JSON)
  | 4 GET /.well-known/oauth-authorization-server[/mcp] (same)
  | 5 POST /oauth/register (DCR)  -> redirect allowlist, rate limit, cap -> oauth_clients + oauth_client_profiles
  v
Member's browser (ChatGPT/Claude opens link)
  | 6 GET /oauth/authorize?...PKCE S256, resource, state  [web group, access:public, controller handles guests]
  |     guest -> /login (Fortify: password / Google / TOTP / passkey) -> SafeIntended returns to /oauth/authorize
  |     member lacks "API access" -> error page on our domain
  | 7 Consent page (Inertia): client from OUR registry + redirect host, module toggles, health/finance unticked
  | 8 POST /oauth/authorize (approve) [web, CSRF, access:api, 423 re-auth when sensitive scopes]
  |     -> grant row in api_grants, scopes narrowed, Inertia::location(redirect to client with code+state)
  v
ChatGPT/Claude servers
  | 9 POST /oauth/token (form or JSON) [sessionless, throttled] -> JWT access (60 min; 2 min staging) + rotating refresh
  | 10 POST /mcp with Bearer -> mcp group: RejectNonBearer, auth:api, EnsureApiTokenActive (grant by token_id OR by user+client)
  |      -> laravel/mcp Server -> CapabilityTool (shouldRegister: scope AND live level) -> CapabilityRunner
  |         (kill switch, scopes, level, validation, audit BEFORE handler, handler)
  | 11 refresh: POST /oauth/token grant_type=refresh_token -> RotatingRefreshRepo (grace 10 s, reuse => revoke chain + grant)
```

### Recommended structure
```
app/Mcp/FamilyHubServer.php           # Server subclass, boot() builds tools from the registry, pagination 100
app/Mcp/CapabilityTool.php            # one Tool instance per exposed capability
app/Mcp/McpExposure.php               # reads app/Api/Parity/mcp-exclusions.php
app/Http/Controllers/Mcp/McpController.php          # POST starts the server; GET/DELETE -> 405
app/Http/Controllers/Oauth/{Metadata,Register,Authorize,Approve,Deny}Controller.php
app/Oauth/{OauthGrantService,ClientRegistry,RedirectAllowlist,RotatingRefreshRepository,ConsentScopes}.php
app/Http/Middleware/Mcp/{McpAuthenticate401,...}    # or reuse Api middleware with a 'mcp' variant
routes/oauth.php  routes/mcp.php      # named, access-ruled (no closures)
config/oauth.php                      # platforms, redirect patterns, TTL, grace, DCR caps
app/Api/Parity/mcp-exclusions.php     # capability name => reason
resources/js/Pages/Oauth/Authorize.vue, Pages/Settings/ConnectedApps.vue
```

### Pattern 1: Registry tools hosted by laravel/mcp [RUN]
```php
// Source: scratch spike, laravel/mcp v1.3.0 vendor source. Server::boot() runs in start(); ServerContext::tools() calls
// Primitive::eligibleForRegistration() -> shouldRegister() via the container for EVERY tools/list and tools/call.
final class CapabilityTool extends Tool {
    public function __construct(private readonly Capability $cap) {}
    public function name(): string { return $this->cap->name; }
    public function description(): string { return $this->cap->description; }
    public function shouldRegister(): bool {                       // hidden unless scope AND live level
        $ctx = app(ApiContext::class); $user = request()->user('api');
        return $user && array_diff($this->cap->requiredScopes(), $ctx->scopes) === []
            && ($this->cap->module === null || app(AccessGate::class)->allows($user, $this->cap->module, $this->cap->level));
    }
    public function toArray(): array {                             // raw JSON Schema from RuleMapper, not the Illuminate builder
        $schema = app(RuleMapper::class)->object($this->cap->rules);
        foreach ($this->cap->params as $p => $t) { $schema['properties'][$p] = $t === 'uuid' ? ['type'=>'string','format'=>'uuid'] : ['type'=>'integer']; $schema['required'][] = $p; }
        $schema['properties'] = (object) ($schema['properties'] ?? []);   // {} not []
        $schema['additionalProperties'] = false;
        return ['name'=>$this->name(), 'title'=>$this->title(), 'description'=>$this->description(), 'inputSchema'=>$schema,
                'annotations'=>['title'=>$this->title(), 'readOnlyHint'=>$this->cap->readOnly, 'destructiveHint'=>$this->cap->destructive,
                                'idempotentHint'=>$this->cap->readOnly, 'openWorldHint'=>false]];
    }
    public function handle(Request $request): Response|ResponseFactory {
        $args = $request->all(); $params = array_intersect_key($args, $this->cap->params); $input = array_diff_key($args, $params);
        $r = app(CapabilityRunner::class)->run($this->cap, request()->user('api'), app(ApiContext::class), $input, $params);
        if ($r['status'] >= 400) return Response::error(json_encode($r['body']));       // isError:true, content = the ApiDenied envelope
        return $r['body'] === [] ? Response::text('ok') : Response::structured($r['body']); // structured() throws on [] -> guard
    }
}
final class FamilyHubServer extends Server {
    public int $maxPaginationLength = 100; public int $defaultPaginationLength = 100;   // package default 15/50 would paginate
    protected function boot(): void { $this->tools = array_map(fn ($c) => new CapabilityTool($c), McpExposure::capabilities()); }
}
```
Measured [RUN]: with a Parent token holding every scope, 97 tools were visible and `tools/list` was 56 271 bytes (about 580 bytes per tool, no outputSchema). A `todo:read todo:write` token saw 8 tools; `finance_*` hidden and a direct `tools/call finance_list_accounts` returned `-32602`. A refused call (`todo_get_task` with a non-numeric id) returned HTTP 200 with `isError:true` and the `not_found` envelope. `structuredContent` and a text copy are produced by `Response::structured()` automatically. No `outputSchema` was emitted (optional in MCP; add later from `Exporter` response schemas if clients want it).

### Pattern 2: own MCP route + controller (named, access-ruled)
```php
// routes/mcp.php (inside Route::middleware('mcp')->group in bootstrap/app.php `then:`)
Route::get('/mcp', [McpController::class, 'notAllowed'])->name('mcp.get');      // 405, Allow: POST, no auth, no body
Route::delete('/mcp', [McpController::class, 'notAllowed'])->name('mcp.delete');
Route::post('/mcp', [McpController::class, 'handle'])->name('mcp.server')
    ->middleware([ValidateOrigin::class, ReorderJsonAccept::class, ValidateMcpHeaders::class, 'throttle:api-default']);
// McpController::handle: $t = new HttpTransport($request); app(FamilyHubServer::class, ['transport'=>$t])->start(); return $t->run();
```
`ValidateOrigin`, `ReorderJsonAccept`, `ValidateMcpHeaders` are the package's own middleware [SRC]. Origin: absent Origin passes (server-to-server connectors), `localhost` passes, otherwise only `app.url` or `config('mcp.allowed_origins')`; an evil Origin returned 403 [RUN]. The `mcp` group = `NoStoreDynamicResponses`, `ForceJsonAccept` (an unauthenticated POST without `Accept: application/json` was redirected 302 to /login by the default exception path [RUN]), `RejectNonBearer`, `auth:api`, `EnsureApiTokenActive`; deliberately no session/cookie/CSRF/Inertia. Extend the exception renderer in `bootstrap/app.php` to treat `mcp` like `api/*` (`$request->is('api/*', 'mcp')`) and add `WWW-Authenticate: Bearer resource_metadata="{APP_URL}/.well-known/oauth-protected-resource/mcp"` on 401 (header only with `error="invalid_token"` when a token was presented). Build all URLs from `config('app.url')`, not the request (the dev stack produced `http://localhost/...` without the port, i.e. request-derived URLs follow the Host header [RUN]).

Test harness: `EndpointMatrixTest` requires every non-ignored route to be named, in the matrix, and to carry `access:*` or (`api.` name + `capability`); extend that test for `mcp.*` names (a `mcp.bound` marker middleware or `access:public` plus a bearer row) and add rows in a new `tests/Support/EndpointMatrix/oauth.php`.

### Pattern 3: authorize with narrowing, approve via Inertia::location [RUN for narrowing]
```php
// Approve: session-bound auth_token check is Passport's RetrievesAuthRequestFromSession (pulls authToken + serialized request).
$authRequest = $this->getAuthRequestFromSession($request);
$chosen = ConsentScopes::validated($request->user(), $request->input('scopes', []));     // intersect with ApiScopes::all(), delete needs a write scope
$authRequest->setScopes(array_map(fn ($s) => new Scope($s), ['mcp:use', ...$chosen]));    // league 9.5: setScopes() is public
$authRequest->setAuthorizationApproved(true);
$grants->replaceFor($user, $client, ['mcp:use', ...$chosen]);                              // api_grants kind=oauth, one active row per (user, client)
$response = $this->convertResponse($this->server->completeAuthorizationRequest($authRequest, $psrResponse));
return $request->header('X-Inertia') ? Inertia::location($response->headers->get('Location')) : $response;
```
Why `Inertia::location`: the consent form posts by XHR; a 302 to `https://chatgpt.com/...` would be followed by `fetch` (CORS failure). The 409 + `X-Inertia-Location` makes the client do `window.location =`, which is a navigation, so the global CSP `form-action 'self'` (present on every response today [RUN: header seen]) does not apply. A native `<form>` post that 302s to another origin would be blocked by Chrome's form-action enforcement on redirects [ASSUMED, known behaviour]. Always show consent: write our own `authorize()` (validate request -> guest handling -> consent), never `hasGrantedScopes` auto-approve.

### Pattern 4: rotation, grace, reuse detection [RUN prototype]
Bind `Laravel\Passport\Bridge\RefreshTokenRepository` to a subclass (the provider resolves it from the container, [SRC] lines 193/204/217). `revokeRefreshToken($id)`: also `Cache::put('rt-rotated:'.$id, true, 10)`. `isRefreshTokenRevoked($id)`: row missing -> true; not revoked -> false; revoked but cache flag present -> false (grace: a retried refresh with the same old token yields a fresh pair, returned 200 [RUN]); revoked and past grace -> reuse: revoke every access and refresh token of (user, client) and the OAuth grant, audit `oauth_refresh_reuse`, return true (`invalid_grant`, hint "Token has been revoked"). After a late reuse the newest refresh token returned 400 and the newest access token 401 [RUN]. League revokes the previous access token on every refresh (old access token -> 401 [RUN]); cache is the DB store in production (no Redis), fine for a 10 s flag. Prototype used the cache; prefer an indexed `rotated_at` column if the planner wants it surviving a cache clear.

### Anti-patterns
- Using stock `AuthorizationController` or `Mcp::oauthRoutes()`/`Mcp::web()` (see Summary).
- Trusting `client_name` from DCR on the consent screen (attacker chosen). Derive the name from the matched platform entry; show the redirect host.
- Putting module scopes only in the JWT: a narrowed consent must take effect without waiting for refresh; the grant is the authority (token scopes AND grant scopes, already how `ApiContext::for()` works).
- Echoing `error.message` details to the model for 5xx: keep the ApiDenied envelope.

## Don't Hand-Roll

| Problem | Don't build | Use | Why |
|---|---|---|---|
| PKCE, auth codes, JWT signing, refresh tokens, revocation check | custom OAuth | Passport + league (already installed) | security critical; league validates verifier, code replay (400 [RUN]), redirect exactness |
| JSON-RPC framing, protocol versions, 202 for notifications, pagination cursor | custom controller | laravel/mcp `Server` | proven [RUN]; handles legacy `initialize` (2025-03-26/06-18/11-25) and the stateless 2026-07-28 `_meta` form |
| Tool input schema | hand-written arrays | existing `RuleMapper` | already drives OpenAPI; one source |
| Sensitive re-auth | new gate | `SensitiveSession::recentlyConfirmed()` + `StaleGateResponse` (423 handled by `staleGate.js`) | existing dialog, passkey/TOTP aware |
| Safe return after login | custom intended handling | `SafeIntended` (path + query allowed; Google, TOTP, passkey all call `pull`) [SRC] | `/oauth/authorize?...` survives login |
| Rate limits | custom counters | `RateLimiter` named limiters (`api-default/sensitive/ai`) | per-grant keys exist |

Metadata JSON documents are trivial (about 15 lines each): write them by hand from `config('app.url')` rather than depending on the package's closures.

## Spike 1 results: laravel/mcp (verified)

| Question | Answer | Evidence |
|---|---|---|
| Host runtime-generated instances? | Yes: `Server::$tools` accepts `Tool` instances; fill in `boot()` | [RUN] |
| Dynamic visibility | `shouldRegister()` on the instance, container-called per request | [RUN] 8 vs 97 tools |
| Name constraints | None enforced by the package; our max is 33 chars (limit 64); `^[a-z0-9_]+$` | [SRC][RUN] |
| Annotations | Attributes only on classes; for instances override `toArray()` (as above) | [SRC] |
| Schema from arrays | override `toArray()`; Illuminate builder is bypassed | [RUN] |
| structuredContent + text | `Response::structured($array)`; throws on `[]` | [SRC][RUN] |
| Stateless | no session header/cookie, 202 on notification, no SSE unless a method returns a generator | [RUN] curl via nginx |
| GET/DELETE | 405 `Allow: POST` | [RUN] |
| Route names | `Mcp::web()` names only the POST route; GET/DELETE are `generated::...` closures | [RUN] |
| route:cache | works (closures serialised); upstream #92 not reproduced because our scopes are checked in our middleware, not by `scope:` route middleware | [RUN] |
| Auth + user | our group middleware authenticates; inside a tool use `request()->user('api')` and `app(ApiContext::class)` | [RUN] |
| Origin | `ValidateOrigin` (app.url, localhost, `mcp.allowed_origins`); evil Origin 403 | [RUN] |
| Protocol negotiation | `initialize` echoes a supported client version (unknown -> `2025-11-25`); requests with `_meta` protocolVersion `2026-07-28` take the stateless path | [RUN] |
| Pagination | `tools/list` default 15 / max 50 per page; set both to 100 on the Server | [SRC][RUN] |
| Unauthenticated response | our JSON envelope, 401; header must be set by us (package header needs its own route name) | [RUN] |

Things the runner needs for MCP (do in plan 18-04): `CapabilityRunner::auditCall` hardcodes `'via' => 'rest'` - pass the transport (`mcp`); `EnsureApiTokenActive` builds `ApiContext::for(...)` with default client `'personal'` - pass the OAuth client display name; apply the per-capability throttle inside the tool call (REST applies it as route middleware `throttle:api-{x}`; reuse `RateLimiter::limiter('api-'.$cap->throttle)` keyed by grant id so REST and MCP share one budget); truncate very large text results (for example `health_get_document_text`) with `truncated: true`.

## Spike 2 results: Passport 13 as the OAuth server

| Question | Answer | Evidence |
|---|---|---|
| Own routes with `ignoreRoutes()` | Works: name them `passport.token` / `passport.authorizations.*` only if package code calls `route()`; our own metadata does not, so free naming | [RUN] |
| Middleware groups | metadata, DCR, token: new sessionless `oauth` group (no session/cookie/CSRF; `access:public`); authorize GET: `web` + `access:public` (controller handles guests); approve POST and deny: `web` + `access:api` (+ CSRF); token also `throttle:60,1` | [RUN] guest GET redirected to /login with `url.intended` = full authorize URL |
| Consent narrowing | `setScopes()` on the session-held `AuthorizationRequest`; token carried `mcp:use, todo:read, todo:write` and `/mcp` listed exactly 8 todo/meta tools | [RUN] |
| Can a DCR client get more than `mcp:use`? | Yes, no patch: any client can request any registered scope (`finance:read delete` reached the consent view); `Client::hasScope` is permissive without a `scopes` column. The only control is our consent step | [RUN][SRC] |
| `mcp:use` must be a registered scope | A request with an unregistered scope redirects back with `invalid_scope`. Register it (`Passport::tokensCan(ApiScopes::descriptions() + ['mcp:use' => '...'])`); `ApiScopes::isKnown()` keeps personal tokens from ever receiving it. Update `PassportSpikeTest`/`ApiScopesTest` assertions that compare the Passport vocabulary | [RUN] |
| Advertised `scopes_supported` | Publish only `["mcp:use"]`. ChatGPT requests all advertised scopes by default [DOC]; one baseline scope keeps clients simple, the consent page decides modules | [DOC] |
| Auto-approve trap | stock controller redirected straight to the client twice without consent once an active token existed | [RUN] |
| PKCE | S256 enforced for public clients (missing challenge -> `invalid_request`); **`plain` is accepted** -> reject `code_challenge_method != S256` in our authorize before calling league | [RUN] |
| Redirect validation | exact match; loopback port-agnostic only for `127.0.0.1`/`[::1]`, not `localhost` ([SRC] RedirectUriValidator). Claude Code registers its real `localhost:<port>/callback` via DCR, so exact match works; unknown redirect at authorize -> 401 `invalid_client` JSON (render our own HTML error page for browsers) | [RUN][SRC] |
| `iss` (RFC 9207) | not emitted (callback had `code`, `state` only); do not advertise `authorization_response_iss_parameter_supported`. Then ChatGPT uses `https://chatgpt.com/connector/oauth/{callback_id}`; allow that pattern | [RUN][DOC] |
| `resource` (RFC 8707) | league ignores it; JWT `aud` = client id (not the MCP URL). Validate in our authorize: if present, `rtrim($resource,'/') === rtrim(APP_URL.'/mcp','/')` else error `invalid_target`; document `aud` | [RUN][DOC] |
| Access TTL | `API_ACCESS_TOKEN_MINUTES` already drives `Passport::tokensExpireIn`; `expires_in` 3600 in the response; set 2 on staging | [RUN] |
| Token response | `token_type, expires_in, access_token, refresh_token`; no `scope` field (RFC 6749 wants it when narrowed; low risk, clients did not require it in docs; optional custom response type later) | [RUN] |
| Token endpoint body | form-encoded works and JSON body also works (200) [RUN]; HTTP Basic with empty secret for a public client works (200) [RUN]; `client_credentials` and `password` rejected (400) [RUN]; auth-code replay 400; wrong verifier `invalid_grant`; redirect mismatch `invalid_request`; GET /oauth/token 405 | [RUN] |
| Refresh | rotates; refresh cannot widen scope (`invalid_scope`); old refresh -> `invalid_grant`; **no reuse detection by default** | [RUN] |
| `api_grants` linkage | `activeGrantFor($tokenId)` must fall back to (user, client): lookup `oauth_access_tokens` row then `api_grants where kind='oauth' and user_id and client_id and revoked_at is null`. Needs migration: `token_id` nullable, `client_id char(36)` nullable, partial unique index `(user_id, client_id) where kind='oauth' and revoked_at is null`. After wiring, `/mcp` with the OAuth token returned 200 and `/api/v1/me` also 200 with scopes `[mcp:use, todo:read, todo:write]` (OAuth tokens work on REST too; recommended, one auth model) | [RUN] |
| `revokeRow` | uses `Token::whereKey($grant->token_id)`; with a null `token_id` it silently revokes nothing. Generalise: for kind oauth revoke every access token of (user, client) and their refresh tokens. Same for `revokeAll` and `RevokeTokensOnDemotion`. `ApiGrant` rows for OAuth use `lifetime = unlimited`, `expires_at = null` (refresh TTL governs) | [SRC] |
| `Mcp::oauthRoutes()` | usable for metadata (output below) but see Summary; metadata `Cache-Control: no-cache, private`, no CORS headers (not needed for server-side connectors; MCP Inspector in a browser would need CORS, out of scope) | [RUN] |
| DCR upstream issues | #112 (empty `redirect_uris`): `redirect_uris: []` -> 400 `invalid_redirect_uri` [RUN]; not reproducible; our own DCR validates anyway. PR #87 allowlist: package default still `*`. #92 not reproduced | [RUN] |

### Discovery documents to publish (own controller, built from `config('app.url')`)
```
GET /.well-known/oauth-protected-resource   and   /.well-known/oauth-protected-resource/mcp   (both return the same document)
 { "resource": "{APP_URL}/mcp", "authorization_servers": ["{APP_URL}"], "scopes_supported": ["mcp:use"],
   "bearer_methods_supported": ["header"], "resource_name": "Family Hub" }
GET /.well-known/oauth-authorization-server   and   /.well-known/oauth-authorization-server/mcp
 { "issuer": "{APP_URL}", "authorization_endpoint": ".../oauth/authorize", "token_endpoint": ".../oauth/token",
   "registration_endpoint": ".../oauth/register", "response_types_supported": ["code"],
   "grant_types_supported": ["authorization_code","refresh_token"], "code_challenge_methods_supported": ["S256"],
   "token_endpoint_auth_methods_supported": ["none","client_secret_basic","client_secret_post"], "scopes_supported": ["mcp:use"] }
```
The root protected-resource document must also say `resource: {APP_URL}/mcp` because Claude requires `resource` to equal the MCP URL exactly as entered and probes the path form first, then the root [DOC]. Cache: `Cache-Control: public, max-age=300`. Optional alias `/.well-known/openid-configuration` is not needed (Claude accepts RFC 8414). A ChatGPT forum report traced a "Failed to resolve OAuth client" error to a proxy mutating `/.well-known/oauth-authorization-server/mcp`; our nginx must pass it unchanged [DOC: community thread via search; MEDIUM].

## Spike 3 results: client registration reality (December 2026)

| Topic | ChatGPT | Claude |
|---|---|---|
| Registration methods | CIMD preferred when the AS supports it and the builder chooses it; DCR when configured; **predefined ("User-Defined OAuth Client": client id + optional secret entered in the connector form)**; "Static credentials are used if provided" [DOC developers.openai.com/plugins/build/auth, /api/docs/guides/developer-mode] | DCR and CIMD supported by default; Anthropic-held credentials; **custom connector dialog lets the admin enter an OAuth client id (secret optional)** [DOC claude.com/docs/connectors/building/authentication.md]. Claude uses CIMD only if metadata advertises `client_id_metadata_document_supported` AND `none`; otherwise DCR |
| Redirect URIs | stable `https://chatgpt.com/connector_platform_oauth_redirect` only when the AS supports `iss`; otherwise `https://chatgpt.com/connector/oauth/{callback_id}` (copy the exact value from the connector's management page) | hosted apps (web, desktop, mobile, Cowork): `https://claude.ai/api/mcp/auth_callback` (docs say claude.com variant may follow); Claude Code: loopback on any port (`localhost` and `127.0.0.1`) |
| `iss` (RFC 9207) | only if advertised; then every response including errors must carry it or ChatGPT/Codex reject | not required by Claude doc |
| `resource` | sent on authorize and token requests; "copy into the access token (commonly `aud`)", reject wrong audience | `resource` in PRM must equal the entered URL exactly |
| Token endpoint auth | CIMD: `none`, `private_key_jwt`; others commonly `none`, `client_secret_post`, `client_secret_basic` (vendor guides report `client_secret_basic` works where `post` failed: MEDIUM, third-party) | form-encoded token and refresh requests; `invalid_grant` on dead refresh; rotate refresh for public clients; discovery/registration/token 10 s, refresh 30 s |
| Scopes | requests advertised `scopes_supported` by default | `scope` in the 401 `WWW-Authenticate`, else PRM `scopes_supported` |
| Registration disabled | not documented; a changed/expired client yields `invalid_client`; forum reports "Failed to resolve OAuth client" when neither DCR nor static credentials work | `custom_connection`/client id entry, or fallback chain CIMD > DCR |
| Other | tools without `readOnlyHint` are treated as write actions and need confirmation; sees SSE and streaming HTTP | needs a real `401` (not 200); first `authorization_servers` entry only; egress `160.79.104.0/21`; the AS host must also be reachable by that range |

MCP 2026-07-28 (released 2026-07-28): stateless core, `server/discover`, DCR **deprecated in favour of CIMD but available for at least 12 months**, RFC 9207 `iss` handling and DCR `application_type` added [DOC blog.modelcontextprotocol.io, composio summary: MEDIUM]; Claude says support "is rolling out soon" [DOC claude.com/blog]. laravel/mcp 1.3.0 already handles both the legacy `initialize` handshake and the 2026 stateless form [RUN], so ChatGPT/Claude clients of either vintage work.

**Recommendation (decision for the planner, owner confirmation requested):**
1. Implement our own restricted DCR as the default path (works on both platforms with zero manual steps, and Claude registers a new client on every fresh connection so it must exist). Controls: JSON only, rate limit `throttle:20,1` per IP plus a global cap (for example 60 registrations/hour), redirect URIs must match `config/oauth.php` platform patterns exactly (chatgpt `https://chatgpt.com/connector_platform_oauth_redirect` and `https://chatgpt.com/connector/oauth/{one segment}`; claude `https://claude.ai/api/mcp/auth_callback` and `https://claude.com/api/mcp/auth_callback`; loopback `http://localhost|127.0.0.1|[::1]:{port}/{path}` marked "local app"), max 5 URIs, public client only (`token_endpoint_auth_method none`, `grant_types` forced to authorization_code + refresh_token, `scope` ignored), ignore unknown metadata (`application_type`), hard cap on clients without tokens (for example 100) and a scheduled prune of clients with no consent after 24 h.
2. Keep the pre-registered path open without extra code: an artisan command `oauth:client:create {platform}` that inserts the same two rows (Passport client + profile with `source = manual`), so the owner can switch DCR off by config (`oauth.dcr.enabled=false` -> `registration_endpoint` omitted from metadata and the route returns 404) if the public endpoint worries them. Pre-registered ChatGPT clients need the exact callback URI after the connector exists (two steps), which is why DCR stays the default.
3. Client registry table `oauth_client_profiles` (client_id uuid PK matching `oauth_clients.id`, `platform` string chatgpt|claude|claude_code|local|other, `display_name`, `source` dcr|manual, `registered_at`, `last_consent_at`, `redirect_host`). Display name on the consent screen = platform name from config plus the redirect host ("ChatGPT, redirects to chatgpt.com"); an unknown host is refused at registration, so `other` exists only for manual rows.
4. No CIMD, no `iss` in this phase (both deferred); revisit when DCR removal is announced.

## Spike 4 results: edge

| Item | Finding |
|---|---|
| `Authorization` through nginx to php-fpm | works unchanged: curl with Bearer to `/mcp` via the dev nginx returned 200 [RUN] (`fastcgi-app.conf`, no header stripping) |
| Trailing slash | `POST /mcp/` also returned 200 [RUN]; no redirect |
| `/.well-known/*` | `location / { try_files ... /index.php }` serves it from PHP; the dotfile deny uses `(?!well-known)`, so `/.well-known/oauth-*` returned 200 while `/.env` and `/.git/config` returned 403 and unknown `/.well-known/security.txt` 404 [RUN] |
| No access log | add `location ^~ /oauth/ { access_log off; ... }`, `location = /mcp { access_log off; ... }`, `location ^~ /.well-known/ { ... }` (metadata may be logged; keep consistent: off) in `laravel-locations.conf` with `security-headers.conf` and `fastcgi-app.conf` includes (add_header in a location drops inherited headers: the existing `/api/` block re-includes them). The dev nginx logged `POST /mcp` with the request line [RUN]; `/oauth/authorize?...` carries `state`, `code_challenge` in the query. php-fpm access format already carries no URI. `ApiNginxConfigTest` pattern asserts these locations |
| Body limits | JSON-RPC bodies are small; default 1m is fine. No big uploads over MCP |
| Caching headers | metadata `public, max-age=300`; `/oauth/token`, `/mcp`, consent `no-store` (already `NoStoreDynamicResponses`) |
| CORS | not needed for ChatGPT/Claude (server-side calls); no `Access-Control-Allow-Origin` was emitted [RUN]; do not add. A browser-based MCP Inspector would need it (out of scope) |
| Global CSP | every response carries `form-action 'self'`, `connect-src 'self'`, `frame-ancestors 'none'` and `X-Frame-Options: DENY` [RUN]; consent already framed-protected, and redirect must go through `Inertia::location` (see Pattern 3) |
| Exception path | `/mcp` and `/oauth/token` are not under `api/*`: unauthenticated or bad requests fall into the web exception path and can redirect to /login [RUN, 302]. Extend `shouldRenderJsonWhen` and the JSON renderer to these paths |
| Service worker | `resources/js/sw.js` answers every `navigate` request with `respondWith(fetch(...))` falling back to `offline.html`. Add an early `return` for pathnames starting with `/oauth/`, `/.well-known/`, `/mcp`, `/api/` so OAuth redirects and offline fallback never interfere; keep `scripts/check-sw-precache.mjs` green. Non-navigation requests (`/mcp`, `/api` calls) are not handled by the SW today [SRC] |
| Cloudflare WAF skip | create a custom rule: expression `(starts_with(http.request.uri.path, "/mcp")) or (starts_with(http.request.uri.path, "/oauth/")) or (starts_with(http.request.uri.path, "/.well-known/"))`, action Skip: All managed rules, All rate limiting rules, All Super Bot Fight Mode rules (if on a paid plan), plus "Skip products": Browser Integrity Check and Security Level; log matching requests on. Dashboard: Security > Security rules > Create rule > Custom rules [DOC developers.cloudflare.com/waf/custom-rules/skip/ and /options/] |
| **Bot Fight Mode** | **Cannot be skipped** by WAF custom rules or page rules; it "will not trigger if an IP Access rule matches the request first" [DOC developers.cloudflare.com/bots/get-started/bot-fight-mode/]. Owner action: Security > Bots: if Bot Fight Mode is on, either switch it off for this zone or add IP Access Rules (Allow) for Anthropic `160.79.104.0/21` and the ranges in OpenAI's `chatgpt-connectors.json` (best effort, changes over time [DOC developers.openai.com/api/docs/guides/ip-addresses]). The owner's plan tier is unknown [ASSUMED Free] |
| Cloudflare Access | must not cover `/mcp`, `/oauth/*`, `/.well-known/*`. Admin webmail Access (mail stack) is a different host; nothing to change here, but verify no zone-wide Access policy |
| Proxy URLs | issuer/resource/WWW-Authenticate must be https: build from `APP_URL` (staging `https://...`); trusted proxies already set in `bootstrap/app.php` |
| Latency | discovery, DCR, token should answer far below 10 s; `pm.max_children = 4` is enough for these short calls |

Verify after deploy (script for plan 18-09, curl against staging): `curl -si https://<host>/.well-known/oauth-protected-resource/mcp`, `curl -si -X POST https://<host>/mcp -d '{}'` expecting 401 with `resource_metadata`, then through the real edge from the owner's phone network (shows Cloudflare behaviour).

## Spike 5: tool budget and shape

Inventory [RUN]: 175 capabilities (meta 1, todo 8, shopping 26, recipes 24, wishlist 33, finance 27, health 56); 9 return files (`ApiFile`: shopping 2, recipes 1, wishlist 2, health 4); 7 accept uploads; longest name 33 chars; longest description 297 chars; 6 AI-throttled health/recipes/wishlist capabilities plus batch ones.

**Rules for exclusion (enforce by test, not by taste):** (a) `responseType = file` or multipart/file rules -> REST-only (no base64 or URLs over MCP: MCP image/blob content bloats context, ChatGPT/Claude handle it inconsistently, and health documents must not travel as inline blobs); expose `health_get_document_text` (extracted text, size-capped) and metadata instead [ASSUMED capability of the clients is irrelevant]; (b) `throttle = ai` -> REST-only (AI-calling-AI loops burn the owner's subscription budget); (c) multi-step wizards (import preview/stage/commit/undo, upload batches) -> REST-only; (d) human attestation steps (`health_verify_*`, `health_set_ai_consent`, AI accept/reject/undo) -> REST-only so an assistant cannot self-certify data or flip consent; (e) administrative or low-value config (stores, groups, member dates, co-buy) -> REST-only for v1; (f) irreversible health deletes -> REST-only for v1 (owner question).

Proposed result: **64 tools of 175** (meta 1, todo 8, shopping 12, recipes 8, wishlist 12, finance 8, health 15). Visible to a default non-sensitive token with delete off: about 38. This overshoots the 15-25 heuristic [LOW confidence heuristic, no source]; levers if a real phone test shows trouble: drop the 8 health `update_*`/`mark_given` tools (-> 60 total) and default only todo+shopping ticked at consent (-> about 18 visible). Cost measured: about 580 bytes per tool in `tools/list` (about 150 tokens), so 38 tools is about 6k tokens, acceptable.

| Module | Tools (capability names) | REST-only (reason) |
|---|---|---|
| meta | `api_whoami` | - |
| todo (8) | all: `todo_list_tasks, todo_get_task, todo_list_members, todo_create_task, todo_update_task, todo_set_task_status, todo_skip_task, todo_delete_task` | - |
| shopping (12) | `shopping_list_lists, shopping_get_list, shopping_create_list, shopping_update_list, shopping_delete_list, shopping_finish_list, shopping_copy_list, shopping_add_items, shopping_update_item, shopping_set_item_state, shopping_delete_item, shopping_list_catalog` | `lock_list` (state), `mail_list` (sends e-mail), 6 image get/upload/delete (binary), catalog create/update/delete and store create/update/delete (config, 6) |
| recipes (8) | `recipes_list_recipes, recipes_get_recipe, recipes_create_recipe, recipes_update_recipe, recipes_delete_recipe, recipes_set_favourite, recipes_preview_shopping, recipes_add_to_shopping` | 5 photo (binary), `set_visibility`, `tick_ingredient, mark_step, set_note, set_servings, reset_progress` (cooking UI state), 5 import (AI) |
| wishlist (12) | `wishlist_get_own_list, wishlist_create_wish, wishlist_update_wish, wishlist_delete_wish, wishlist_mark_received, wishlist_get_member_list, wishlist_get_group_list, wishlist_list_occasions, wishlist_create_occasion, wishlist_reserve_wish, wishlist_cancel_reservation, wishlist_list_gift_shopping` | `unmark_received`, groups (create/update/delete/set_members/leave), occasion update/delete, `set_member_dates`, `search_namedays`, 4 image incl. fetch, 3 link-preview (network fetch + binary), co-buy open/close, contribution set/withdraw |
| finance (8) | `finance_get_overview, finance_list_accounts, finance_list_transactions, finance_list_categories, finance_list_recurring, finance_create_transaction, finance_update_transaction, finance_delete_transaction` | categories create/update/delete, budgets x3, recurring create/update/delete, bills x3, import x7 (wizard + upload) |
| health (15) | `health_list_people, health_get_person, health_get_emergency_card, health_list_documents, health_get_document_text, health_search`, `health_create_visit/update_visit`, `..._allergy` x2, `..._medication` x2, `..._vaccination` x2, `health_mark_vaccination_given` | person create/update/delete/restore, `restore_record`, `set_ai_consent`, 4 record deletes, document upload/update/delete/delete_text, 10 upload-batch, 3 file/preview/page, 7 AI run/review, 4 `verify_*`, 3 export |

Naming: keep the registry name unchanged (`module_verb_object`, already <= 33 chars, snake_case matches OpenAI function-name charset). Description: keep the registry text (<= 300 chars) and snapshot it (`tests/Feature/Mcp/ToolsListSnapshotTest.php` + committed `tests/Fixtures/mcp-tools.json` regenerated by an artisan command with `--check`, same pattern as `api:openapi --check`). Annotations: `readOnlyHint` from `Capability::$readOnly` (ChatGPT treats a tool as read-only only with that hint and asks confirmation for others [DOC]), `destructiveHint` from `$destructive`, `idempotentHint` = readOnly, `openWorldHint` false.

**Parity rule:** new file `app/Api/Parity/mcp-exclusions.php` (`capability_name => reason`) mirroring the existing `ApiParity` pattern. Test: every capability is either an exposed tool or listed with a reason (>= 20 chars, same rule as `ApiParity`); no stale entries; and hard invariants: any capability with `responseType = file`, upload rules, `throttle = ai`, or a `verify`/`consent` name MUST be excluded; every exposed tool name is <= 64 chars and unique; every exposed tool has a description <= 300 chars. Default is "exposed unless excluded" so the standing rule (every app change surfaces in API and MCP) holds, with the invariants as the fail-closed fence.

## Spike 6: "API access" permission

Current model [SRC]: `Module` enum (6 cases) x `AccessLevel` (none/view/edit) stored in `module_permissions`; `AccessGate::levels()`, `PermissionService::save()` (requires every module key), `UpdatePermissionsRequest` (rejects unknown fields), `Preset::grants()` (per-module only), matrix UI `PermissionMatrix.vue` / `PermissionsTab.vue`, `RequireAccess` rules `public|guest|authenticated|admin|module|recent`. `Module::cases()` is iterated by `AccessGate::levels`, `PermissionService`, `Preset`, `UpdatePermissionsRequest`, `WhoAmI`, and tests (`ApiScopesTest`, `PresetTest`, `AccessGateTest`, `ApiMatrix`).

**Least invasive design: a boolean on the user, not a new Module case.** A new `Module` case would add an "api" level to every `Module::cases()` loop (whoami output, scope vocabulary tests, preset width, six matrix rows becoming seven) for a flag that has no view/edit meaning.
- Migration: `users.api_access boolean not null default false` (existing members stay off; admins pass through code).
- `User::mayUseApi(): bool` = `canSignIn() && (is_admin || api_access)`. Children without sign-in return false. Put it in one place.
- `RequireAccess`: new rule `access:api` -> `$user->mayUseApi()` else 403 (fail closed default already). Used by the consent approve/deny routes and the member connected-apps routes; the GET authorize controller checks it itself and renders our error page.
- Setter: a small `ApiAccessGrantService::set(User $actor, User $member, bool $on)` (admin only, audited with a new `AuditEvent::ApiAccessGranted` carrying `member`, `value`), wired to the existing permissions save endpoint by accepting an optional `api_access` boolean in `UpdatePermissionsRequest` (the "unknown field" guard must allow exactly this key) so one Save in the matrix covers it; UI: one extra row/toggle "AI assistants (API access)" in `PermissionMatrix.vue`, not part of presets (document: "No preset grants it; the admin switches it on per member").
- Enforcement points: (1) consent screen (authorize GET and approve POST), (2) connected-apps page, (3) **live at request time** in `EnsureApiTokenActive` for `kind = 'oauth'` grants (a member who loses the flag stops working on the next call), plus revoke their OAuth grants in the same transaction when the flag is turned off (like `RevokeTokensOnDemotion`), audited. Personal admin-created tokens stay as in phase 17.
- Preset defaults: all four presets false (column default); add one `PresetTest` assertion so nobody changes it silently. Staging seed: give the demo parent `api_access = true` so acceptance in phase 19 can connect (check `StagingSeedTest`/`StagingDemoSeedTest` for count assumptions).
- Matrix/arch impact: `EndpointMatrixTest` rows are evaluated for the seven fixed roles; the new routes get rows where `admin` passes and every other role gets 403 (default off), and a separate Feature test creates an `api_access = true` member (do NOT add an eighth role to every row). `PermissionsController` tests must still send all six modules. `AdminRoleWriteScanTest` pattern exists for `is_admin` writes: add a similar scan so `api_access` is only written by the service.

## Spike 7: consent UX and security

- Page `resources/js/Pages/Oauth/Authorize.vue` (Inertia, reuse `UiField`/dialog components; consent summary renders the redirect host in a large font, client display name from the registry, a "named by the app, not verified" note is unnecessary because the name comes from our config). Props: client (display name, platform, redirect host), requested scope (just `mcp:use`), toggles per module (todo, shopping, recipes, wishlist, finance, health) each read/write, `health:documents` and `delete` as separate, clearly marked checkboxes, plus "you can disconnect any time in Settings > Connected apps". Defaults: non-sensitive modules read+write ticked [ASSUMED, owner question], finance and health unticked, `delete` unticked. Toggles that the member's live level cannot support are disabled with a reason (module level none), because effective right = scope AND level.
- CSRF/state: POST approve goes through the web group CSRF plus Passport's session-bound `auth_token` (random, pulled once) [SRC]; `state` is carried by league and echoed in the redirect; require `state` (reject missing) in our authorize.
- Re-auth: approve POST checks `SensitiveSession::recentlyConfirmed()` when any sensitive scope is chosen and answers `StaleGateResponse::make('confirm_required', $user)` (423) for Inertia writes; `staleGate.js` opens the existing dialog and replays. A login a moment ago normally satisfies it.
- Fortify login: guest GET authorize -> `/login`, `url.intended` holds the full authorize URL [RUN]; `SafeIntended` allows path + query and is pulled by password login, Google callback, TOTP challenge and passkey paths [SRC]. Add a test per path that the member lands back on `/oauth/authorize`.
- Clickjacking: `frame-ancestors 'none'` and `X-Frame-Options: DENY` already global [RUN]; assert on the consent response in tests. Referrer: keep strict-origin-when-cross-origin; no third-party assets.
- E-mail on grant: new `ApiConnectedNotification` (name, scopes, client display name, time, "wasn't you? disconnect here" link); sent after commit like `ApiTokenCreatedNotification`; never contains codes or tokens.
- Redirect after approve/deny: deny returns `access_denied` redirect with `state` through the same `Inertia::location` path.
- Error page on our domain: unknown client or redirect (league `invalid_client`/`invalid_request` before any redirect is allowed) must render an Inertia error (translated) instead of the raw JSON seen now [RUN].
- In-app browsers: whether ChatGPT iOS opens the authorize URL in an embedded webview that Google blocks is **unverified** (one forum user suspects it for a different Google OAuth case; Google's policy forbids OAuth in embedded user agents [DOC developers.google.com/identity/protocols/oauth2/policies]) [ASSUMED]. Degrade without UA sniffing: when the stored intended URL starts with `/oauth/authorize`, show a short note under the login form and the Google button ("If Google sign-in is refused in this browser, use e-mail and password, or open this page in Safari/Chrome") and make sure the e-mail+password+TOTP path is complete there. Passkeys inside webviews are also untested: phase 19 device test.
- Installed PWA: iOS standalone PWAs do not capture links opened from other apps [ASSUMED]; Android Chrome may open in-scope links in the PWA [ASSUMED]. Mitigation in code: SW bypass for `/oauth/` navigations (spike 4); manifest scope stays `/`. Mark both as phase 19 device checks.
- The member who is not allowed API access sees "Ask the family admin to enable API access for you" on our domain; the client gets `access_denied`.

## Spike 8: plan and wave breakdown (target 2-3 tasks, <= ~15 files each, waves <= 4 parallel)

| Wave | Plan | Owns (files) | Notes |
|---|---|---|---|
| 0 | 18-01 Foundations | `composer.json/.lock`, `config/oauth.php`, `config/mcp.php` (publish, `allowed_origins` unset), `AppServiceProvider` (register `mcp:use`, bind RotatingRefreshRepository, `Passport::authorizationView`), migrations (`api_grants` client_id/token_id nullable + partial unique, `oauth_client_profiles`, `users.api_access`), `ApiGrant`, `PassportSpikeTest`/`ApiScopesTest` fixes, `AuditEvent` cases | everything else depends on it |
| 1 | 18-02 API access permission (backend) | `User`, `RequireAccess` (`access:api`), `ApiAccessGrantService`, request/controller, observer + revoke, audit, tests, matrix rows | parallel |
| 1 | 18-03 Discovery + DCR + registry | `routes/oauth.php` (well-known x4, register), `Metadata/Register` controllers, `RedirectAllowlist`, `ClientRegistry`, `oauth:client:create`, `oauth:prune-clients` (+scheduler), `oauth` middleware group + exception rendering, tests, EndpointMatrix `oauth.php` | parallel |
| 1 | 18-04 MCP tools + server | `FamilyHubServer`, `CapabilityTool`, `McpExposure`, `mcp-exclusions.php`, runner `via` + client param, throttle bridge, snapshot command + fixture, parity test | parallel |
| 1 | 18-05 MCP transport/auth | `routes/mcp.php`, `McpController`, `mcp` group, 401 header, exception renderer for `mcp`, `EnsureApiTokenActive` oauth lookup + live api_access check, matrix `mcp.*` rows, role x scope x module MCP matrix, sessionless/no-cookie tests | parallel; depends on 18-01 only |
| 2 | 18-06 Authorize/approve/deny/token + grants | `Authorize/Approve/Deny` controllers, `OauthGrantService`, `ConsentScopes`, PKCE-S256 and `resource` checks, `RotatingRefreshRepository`, token route + throttle, `ApiTokenService` generalised revoke (`revokeRow`, `revokeAll`, demotion), notification, audit, full-flow Pest tests incl. rotation/grace/reuse and staging TTL | needs 18-02, 18-03 |
| 3 | 18-07 Consent page | `Pages/Oauth/Authorize.vue`, error page, login note, `staleGate` wiring, en/sk/pl i18n, help tips + `topics.json`, Vitest + axe | parallel |
| 3 | 18-08 Connected apps + disconnect all | `routes/web/settings-connected-apps.php`, controller, `ConnectedApps.vue`, admin list extension in `ApiAccess.vue`, TOK-05 wiring, manual topic `connected-apps` + `api-access`/`who-sees-what` updates in en/sk/pl, help, tests | parallel |
| 3 | 18-09 Edge/ops | `laravel-locations.conf`, `sw.js` bypass, `ApiNginxConfigTest` extension, `docs/ops/server.md` (Cloudflare checklist), curl smoke script | parallel |
| 4 | 18-10 Cached-routes + leak gate | `scripts/verify-oauth-cached.sh`, log-scan test for tokens/codes/refresh values, kill-switch tests for OAuth, final full-suite gate | |
| 4 | 18-11 Staging checkpoint + docs | staging deploy (push main to develop, owner agreed), `docs/mcp.md` generated tool list, SUMMARY with owner actions | owner checkpoints below |

Owner checkpoints (blocking, `human_needed`): (1) Cloudflare: check Bot Fight Mode, add the WAF skip rule and IP Access Allow rules, confirm no Access policy on the three paths; (2) after staging deploy, one connector add from the owner's phone is phase 19, but a dry-run `curl` checklist from the owner's network belongs here; (3) native SK/PL review of consent, connected-apps, API-access strings; (4) answers to the open questions below.

## Common Pitfalls

1. **Auto-approve skips consent** (stock controller) [RUN]. Own controller, always render consent; test "second connect still shows consent".
2. **Refresh replay does not kill the chain** [RUN]. Reuse detection + grace in the repository; test late reuse, in-window retry, and that the grant is revoked.
3. **PKCE `plain` accepted** [RUN]. Reject at authorize; test.
4. **DCR with `*` domains** [RUN]. Own DCR with the allowlist; test evil redirect, cap, rate limit.
5. **OAuth token has no grant** -> `/mcp` 401 [RUN]. (user, client) fallback lookup; `token_id` nullable; `revokeRow` generalised or revoke does nothing.
6. **Request-derived URLs** in metadata and `WWW-Authenticate` follow the Host header [RUN]. Build from `APP_URL`; test with a hostile Host.
7. **Web exception path on `/mcp` and `/oauth/token`** redirects to /login for missing `Accept` [RUN]. Extend JSON rendering.
8. **Redirect to external client after an XHR approve** (CORS, and CSP `form-action`). `Inertia::location`.
9. **`EndpointMatrixTest`** fails on unnamed/closure/un-ruled routes (all package route helpers). Own routes, rows in `oauth.php` matrix.
10. **`PassportSpikeTest` "no oauth routes are registered"** will fail by design; replace with an assertion that only our named oauth routes exist and none from Passport's default registration (`passport.token.refresh`, `passport.clients.*`, `passport.tokens.*`, personal-token and device routes must stay absent).
11. **Unregistered `mcp:use`** -> `invalid_scope` redirect for every client. Register it; keep it out of personal tokens.
12. **Bot Fight Mode not skippable** [DOC]. Owner action must say so explicitly.
13. **JWT `aud` is the client id**, not the MCP URL, while ChatGPT's docs say tokens should carry the resource as audience [DOC]. We are the only resource server and validate resource at authorize; record this as a known deviation in docs.
14. **Old access token dies on every refresh** [RUN]. A client with an in-flight call may see one 401, then refresh; acceptable; do not add a grace for access tokens.
15. **Staging TTL 2 min** multiplies refreshes; the throttle on `/oauth/token` must allow normal refresh bursts (60/min per IP is ample for family use, but shared egress IPs of OpenAI/Anthropic are shared by many tenants: key the limiter by client id from the request body when present, else IP) [ASSUMED].
16. **Group-based grants UI**: `ApiTokenService::list/revokeAll` now return OAuth rows with `token_id = null`; `ApiAccess.vue` and its tests must handle `kind = 'oauth'` and null token.

## Runtime State Inventory

Not a rename/refactor phase, but the migration touches stored state: `api_grants` (existing rows keep `token_id`, `client_id` null), `oauth_clients` (existing personal-access client untouched; new clients are public auth-code clients), `users.api_access` (new, default false: nobody except admins can connect after deploy; staging demo parent must be switched on). No secrets or OS registrations change; Passport keys exist on staging (secrets/passport), production keys are phase 19.

## Environment Availability

| Dependency | Needed for | Available | Notes |
|---|---|---|---|
| Docker + compose | all tests | yes (v29.9.2) | use unique `-p` names and `down -v` |
| PHP 8.4 (image) | laravel/mcp | yes | host PHP is 8.3.6 with vendor built for 8.4: always run PHP inside the container |
| PostgreSQL 18 (compose) | feature tests | yes | test DB `family_hub_test` via `FH_CREATE_TEST_DB` |
| Node/Vitest | consent UI tests | host Node version not checked | run as existing phases do (`npm test`) |
| slopcheck | package audit | no (install denied) | provenance used instead |
| Cloudflare dashboard | WAF/Bot rules | owner only | DNS token cannot do it |
| ChatGPT + Claude accounts | real connector test | owner, phase 19 | plan eligibility for developer-mode custom MCP not confirmed [ASSUMED] |

## Validation Architecture

| Property | Value |
|---|---|
| Framework | Pest 4.7 (PHPUnit 12) for PHP, Vitest 5 for Vue; `RefreshDatabase` on Postgres |
| Config | `phpunit.xml` (sessions array, cache array, `PASSPORT_KEYS_PATH=storage/framework/testing/passport` via `tests/Support/PassportKeys.php`) |
| Quick run | `docker compose -p fh18a run --rm app ./vendor/bin/pest tests/Feature/Oauth tests/Feature/Mcp --compact` then `docker compose -p fh18a down -v` |
| Full | `docker compose -p fh18f run --rm app php -d memory_limit=1G ./vendor/bin/pest --compact` and `down -v` |
| Cached routes | new `scripts/verify-oauth-cached.sh` (copy of `verify-api-cached.sh`, suites `tests/Feature/Oauth tests/Feature/Mcp`) |
| JS | `npm test -- tests/js/oauth tests/js/settings` (consent + connected apps, axe en/sk/pl, existing `a11y-sweep` pattern) |

| Req | Behaviour | Test (file, new = Wave) |
|---|---|---|
| OAUTH-01 | discovery docs, 401 header, S256 only, state required, plain rejected, redirect evil variants, DCR limits/cap/prune | `tests/Feature/Oauth/DiscoveryTest.php`, `RegistrationTest.php`, `AuthorizeTest.php` (18-03/06) |
| OAUTH-02 | consent always shown, narrowing, grant row, e-mail, re-auth 423, deny, error page, api_access gate | `ConsentTest.php` (18-06/07) |
| OAUTH-03 | token exchange, TTL config (2 and 60 min), rotation, grace, reuse kills chain, `invalid_grant`, replay | `TokenTest.php`, `RefreshRotationTest.php` (18-06) |
| OAUTH-04 | connected apps list/revoke/disconnect all, kill switch on OAuth calls, demotion/api_access removal revokes | `ConnectedAppsTest.php`, `Settings/ConnectedAppsPageTest.php` (18-08) |
| OAUTH-05 | sessionless proofs, no cookie, token/code never logged | `Oauth/SessionlessTest.php`, `OauthLogLeakTest.php` (18-10) |
| MCP-01 | initialize/notification/tools list/call, 405, Origin, protocol versions | `Mcp/ProtocolTest.php` (18-05) |
| MCP-02 | filtering by scope and live level, role x scope x module matrix | `Mcp/ToolVisibilityTest.php`, `Mcp/McpMatrixTest.php` (18-04/05) |
| MCP-03 | snapshot, names <= 64, descriptions, annotations | `Mcp/ToolsListSnapshotTest.php` + `tests/Fixtures/mcp-tools.json` (18-04) |
| MCP-04 | parity + invariants (files, ai, verify excluded), audit `via=mcp` before handler, throttle shared | `Mcp/McpParityTest.php`, `Mcp/McpAuditTest.php` (18-04) |
| OPS-01 | nginx locations, no access log, well-known passes, SW bypass | `Api/ApiNginxConfigTest.php` extension, `scripts/check-sw-precache.mjs` (18-09) |
| Matrix | every named route has a row | `Access/EndpointMatrixTest.php` + `tests/Support/EndpointMatrix/oauth.php` |

Sampling: per task `pest <new files> --compact`; per wave the Oauth+Mcp+Api directories; phase gate full suite + cached-routes script + Vitest. Wave 0 gaps: `tests/Feature/Oauth/`, `tests/Feature/Mcp/` directories, a shared `OauthFlow` test helper (PKCE pair, consent, token exchange; start from `tests/Feature/Spike` kept in scratch), `tests/Fixtures/mcp-tools.json`.

## Security Domain

| ASVS | Applies | Control |
|---|---|---|
| V2 Authentication | yes | Fortify login unchanged; consent requires signed-in member with API access; re-auth for sensitive scopes |
| V3 Session management | yes | consent on the web session only; `/mcp` and `/oauth/token` sessionless; token revocation immediate |
| V4 Access control | yes | scope AND live level AND `api_access`; hidden tools; kill switch; OAuth grants die on demotion/flag removal |
| V5 Input validation | yes | redirect allowlist, DCR schema, `resource`, PKCE method, scope intersection; runner validation |
| V6 Cryptography | yes | league/lcobucci JWT, no custom crypto; keys 0600 (phase 17) |
| V7 Logging | yes | no access log on `/oauth` and `/mcp`; audit allowlist of ids; no codes, tokens or bodies |
| V13 API | yes | rate limits per grant, size caps, JSON only |

| Threat | STRIDE | Mitigation |
|---|---|---|
| Open redirect / code theft via rogue redirect | Spoofing | exact redirect match + platform allowlist at DCR, our error page, PKCE S256, `state` required |
| Consent bypass (auto-approve) | Elevation | own authorize, always consent |
| Refresh token theft/replay | Elevation | rotation + reuse detection revokes the chain |
| DCR abuse (client spam, name phishing) | Spoofing/DoS | allowlist, rate limit, cap, prune, display name from our config |
| Confused deputy / token passthrough | Elevation | single resource server; `resource` validated; no upstream calls with the token |
| CSRF on approve | Tampering | web CSRF + session-bound `auth_token` |
| Clickjacking consent | Spoofing | `frame-ancestors 'none'`, `X-Frame-Options` |
| Prompt injection through stored text while health/finance granted | Tampering | out of scope here (phase 19 red team); mitigated by scope opt-in, hidden tools, no AI-on-AI, no verification tools |
| Token in logs | Info disclosure | `access_log off`, php-fpm format without URI, log-scan test |
| Cross-tenant data via MCP | Info disclosure | same runner and Resources as REST (leak suites), role x scope x module matrix on MCP |

## State of the Art

| Old | Current | Impact |
|---|---|---|
| MCP 2025-11-25 handshake + `Mcp-Session-Id` | 2026-07-28 stateless, `_meta` per request, `server/discover` | laravel/mcp 1.3.0 supports both [RUN]; Claude rolling out the new one |
| DCR everywhere | DCR deprecated in favour of CIMD (>= 12 months notice) | ship DCR now, CIMD later |
| ChatGPT "connectors/developer mode" | "Plugins": Add custom MCP server (static credentials, CIMD or DCR) | docs moved to developers.openai.com/plugins |

## Assumptions Log

| # | Claim | Section | Risk if wrong |
|---|---|---|---|
| A1 | Chrome enforces CSP `form-action` on redirects after a native form post | Pattern 3 | low; `Inertia::location` is safe either way |
| A2 | Owner's Cloudflare zone is on a plan where Bot Fight Mode may be enabled (Free assumed) | Spike 4 | owner action wording; verify in dashboard |
| A3 | ChatGPT iOS may open OAuth in an embedded webview that blocks Google sign-in | Spike 7 | login note may be unnecessary, or insufficient |
| A4 | iOS standalone PWAs do not capture external links; Android may | Spike 7 | device test in phase 19 |
| A5 | Default consent ticks (non-sensitive read+write on, delete/finance/health off) | Spike 7 | owner preference |
| A6 | 64 tools / about 38 visible is acceptable to the clients | Spike 5 | pruning levers listed; LOW confidence heuristic |
| A7 | ChatGPT custom-connector eligibility and write-tool support on the owner's plan | Env | blocks phase 19, not 18 |
| A8 | `client_secret_basic` preferred by ChatGPT for user-defined clients (third-party guides) | Spike 3 | only matters for manual clients; public DCR clients use `none` |
| A9 | Limiter keyed by client id behind shared egress IPs is better than IP | Pitfall 15 | tune after staging |
| A10 | slopcheck not run; packages trusted by provenance | Stack | planner may add a human-verify gate if policy demands |

## Open Questions (RESOLVED)

1. **Cloudflare:** which plan, and is Bot Fight Mode on? RESOLVED for planning: owner action, handled in docs/ops/server.md (18-03) and phase 19.
2. **Registration:** RESOLVED: our own restricted DCR is the default (exact platform redirect allowlist, public clients only, rate limit, cap and prune, display name from our config via `oauth_client_profiles`), plus `oauth:client:create` so DCR can be switched off later; no CIMD and no `iss` in this phase.
3. **Default consent ticks:** RESOLVED: Todo, Shopping, Recipes and Wishlist read+write ON; delete, finance and health OFF.
4. **Health via MCP:** RESOLVED: tools only for reading records, adding and updating records; health deletes, file download/upload, AI runs, attestation steps (`health_verify_*`, `health_set_ai_consent`) and import/batch wizards stay REST-only; manifest `app/Api/Parity/mcp-exclusions.php` with hard invariants.
5. **OAuth tokens on REST:** RESOLVED: OAuth tokens work on both `/mcp` and `/api` (same scopes, levels, audit, throttles, kill switch).
6. **API access default:** RESOLVED: boolean `users.api_access` default false, no preset grants it, the admin always has it, turning it off revokes the member's OAuth grants; the staging demo parent gets it ON (staging seed only).
7. **ChatGPT plan:** RESOLVED for planning: owner action, handled in docs/ops/server.md and phase 19.

## Sources

### Primary
- Installed source (scratch copy): laravel/mcp v1.3.0 `Server.php`, `Server/Registrar.php`, `Server/Middleware/*`, `Server/Transport/HttpTransport.php`, `OAuthRegisterController`, `Enums/ProtocolVersion.php`; laravel/passport v13.12.0 `Http/Controllers/*`, `Bridge/*`, `PassportServiceProvider`, `Client.php`; league/oauth2-server 9.5.0 `RefreshTokenGrant`, `RedirectUriValidator`, `AuthCodeGrant`.
- https://developers.openai.com/plugins/build/auth and https://developers.openai.com/apps-sdk/build/auth (registration methods, redirect URIs, `iss`, `resource`, scopes)
- https://developers.openai.com/api/docs/guides/developer-mode (static credentials, read-only hint, add custom MCP server)
- https://claude.com/docs/connectors/building/authentication.md (DCR/CIMD/Anthropic creds, callbacks, 401, latency, rotation)
- https://developers.cloudflare.com/bots/get-started/bot-fight-mode/ and https://developers.cloudflare.com/waf/custom-rules/skip/ and `/skip/options/`

### Secondary (MEDIUM)
- https://developers.openai.com/api/docs/guides/ip-addresses (connector IP manifest, best effort)
- https://composio.dev/blog/mcp-2026-07-28-update-statelessness-apps-auth, https://claude.com/blog/bringing-mcp-2026-07-28-to-claude, blog.modelcontextprotocol.io 2026-07-28 posts (search results; spec page itself not fetched)
- OpenAI community threads on `Failed to resolve OAuth client` and manual client entry (Airtable, Salesforce, Boomi guides via search): third-party

### Tertiary (LOW)
- Embedded webview behaviour of ChatGPT iOS (single forum report), tool-count heuristic.

## Metadata

**Confidence:** Standard stack HIGH (installed and exercised); Architecture HIGH for spikes 1, 2, 4 (executed), MEDIUM for registration (docs only, no real client); Pitfalls HIGH where tagged [RUN]; tool budget LOW-MEDIUM.
**Research date:** 2026-12-04. **Valid until:** about 2026-12-31 for connector requirements (ChatGPT docs moved recently), 30 days for package behaviour.
