# Phase 18: MCP server + OAuth (issue #30) - Context

**Gathered:** 2026-12-04
**Status:** Ready for planning
**Source:** Owner decisions in interactive sessions + `.planning/research/` + phase 17 results

<domain>
## Phase Boundary

OAuth 2.1 authorization server (Authorization Code + PKCE S256, rotating refresh tokens), consent screen, discovery metadata, connected-apps management, and the remote MCP server at `/mcp` (Streamable HTTP, stateless JSON over POST) whose tools are generated from the SAME capability registry built in phase 17 (175 operations today), plus edge/ops work and a staging deploy. Real-device acceptance (ChatGPT iPhone, then Claude), red team, production rollout and final docs belong to phase 19. Requirements: OAUTH-01..05, MCP-01..04, OPS-01.
</domain>

<decisions>
## Implementation Decisions (locked)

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

### Owner decisions after the phase 18 research (2026-12-04), LOCKED
- Client registration: ship our OWN restricted DCR as the default (exact platform redirect allowlist: chatgpt `connector/oauth/*` and the stable `connector_platform_oauth_redirect`, `claude.ai` and `claude.com` callbacks, loopback with any port; public clients only; rate limit, cap and prune; display name from our config never from `client_name` via an `oauth_client_profiles` table; an `oauth:client:create` command so DCR can be switched off later). No CIMD and no `iss` in this phase.
- Do NOT use `Mcp::web()` or `Mcp::oauthRoutes()` (unnamed closures, no access rules, default allows any redirect domain): own named access-ruled routes and a small controller that starts the laravel/mcp Server with registry-generated `CapabilityTool` instances (research verified this works without patching).
- Passport defaults that must be overridden (each reproduced in the spike): stock AuthorizationController auto-approves without consent once a token with the same scopes exists; PKCE `plain` accepted; no refresh-token reuse detection (implement the `Bridge\RefreshTokenRepository` subclass with a 10 s grace window and chain revocation as prototyped); DCR accepts arbitrary redirect URIs. `mcp:use` must be registered with Passport. OAuth tokens need a grant lookup by (user, client): migration with `token_id` nullable, `client_id`, partial unique index on `api_grants`. The approve step returns `Inertia::location()`, not a 302.
- Default ticks on the consent screen: Todo, Shopping, Recipes and Wishlist read+write ON; delete, finance and health OFF (member ticks them one by one).
- OAuth tokens work on BOTH `/mcp` and the REST API `/api` (same scopes, levels, audit, throttles, kill switch).
- Health over MCP: tools only for reading records, adding and updating records. REST-only: health deletes, file download/upload, AI runs, attestation steps (`health_verify_*`, `health_set_ai_consent`) and import/batch wizards. Parity rule: manifest `app/Api/Parity/mcp-exclusions.php` with hard invariants (file, upload and `ai`-throttled capabilities must be excluded). Tool budget as in research (~64 tools, ~38 visible to a default token; pruning levers documented).
- The runner's hardcoded `'via' => 'rest'` becomes `rest|mcp`; per-capability throttle also applies inside tool calls.
- "API access" permission as a boolean `users.api_access` (default false), `User::mayUseApi()`, new `access:api` rule; NOT a Module enum case; no preset grants it automatically; the staging demo parent gets it ON (staging seed only) for acceptance; turning it off revokes that member's OAuth grants; admin always has it.
- Cloudflare: Bot Fight Mode cannot be skipped by a WAF rule: the owner must turn it off for the zone or add IP Access Allow rules in addition to the WAF skip rule for `/mcp`, `/oauth/*`, `/.well-known/*` (owner dashboard action; ask the owner for the Cloudflare plan and whether Bot Fight Mode is on at the ops step, and write precise steps in docs/ops/server.md).
- Existing tests to update (known from research): `PassportSpikeTest` (no oauth routes registered), `ApiScopesTest`; `revokeRow`, `revokeAll` and `RevokeTokensOnDemotion` must handle OAuth grants with null `token_id`; JWT `aud` is the client id (documented deviation).

### Claude's Discretion
- Tool-count budget (research suggests ~40-60 total, ~15-25 visible to a default token, LOW confidence heuristic): decide which of the 175 capabilities become MCP tools by default vs. REST-only (e.g. batch/review/file-heavy ones), document the choice and keep a parity test; exact consent screen layout; discovery route names; client registry table design.
</decisions>

<canonical_refs>
## Canonical References

- `.planning/research/SUMMARY.md`, `STACK.md`, `FEATURES.md`, `ARCHITECTURE.md`, `PITFALLS.md`
- `.planning/ROADMAP.md` (Phase 18), `.planning/REQUIREMENTS.md` (OAUTH-01..05, MCP-01..04, OPS-01)
- `.planning/phases/17-rest-api-tokens-issue-30/17-*-SUMMARY.md` and `17-VERIFICATION.md` (what exists: capability registry, runner, ApiContext, api_grants with user_id/created_by_id, ApiTokenService, kill switch, throttles, ApiDenied details, ConsentAudit, OpenAPI exporter, Settings > API access, nginx `/api/` locations)
- `app/Api/`, `routes/api.php`, `routes/web/settings-api.php`, `bootstrap/app.php`, `app/Providers/AppServiceProvider.php`, `config/api.php`, `docs/ops/server.md`, `compose.server.yaml`, `docker/nginx/snippets/`
- GitHub issue #30 and its decision comments
</canonical_refs>

<specifics>
## Specific Ideas

ChatGPT first (iPhone), then Claude. Staging access-token TTL 2 minutes during acceptance. Gemini only if an eligible account exists.
</specifics>

<deferred>
## Deferred Ideas

Real-device acceptance, prompt-injection red team, log scan sign-off, production rollout and keys, data-protection note (phase 19); MCP Apps/UI resources, prompts/resources primitives, CIMD, per-person health token restriction.
</deferred>
