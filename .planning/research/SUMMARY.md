# Project Research Summary: FamilyHUB v1.2 (API + MCP server, issue #30)

**Researched:** 2026-12-03. **Confidence:** MEDIUM-HIGH. Repo integration points were read from the code; Passport and laravel/mcp behaviour is from docs and not yet run (phase 2 spikes). Details: STACK.md, FEATURES.md, ARCHITECTURE.md, PITFALLS.md in this folder.

## Executive summary

v1.2 exposes every module (to-do, wishlist, shopping, recipes, finance, health) to AI agents through a REST API and a remote MCP server hosted inside the existing Laravel app. Build one **capability layer** with two thin transports (REST, MCP) and one auth model. Both transports call the same service and Query classes the web UI uses. A single runner enforces: effective right = token scope AND live `AccessGate` level AND record-level visibility. Tokens carry scopes only, never permission levels, so a demotion in the UI narrows every token at once.

- **Auth:** Laravel Passport 13 (JWT access tokens + DB revocation check on every request, auth code + PKCE S256, rotating refresh tokens). Default 1-year access TTL must be overridden (about 1 h in prod, 2 min on staging to force refresh during acceptance).
- **MCP:** `laravel/mcp` ^1.3, stateless JSON over POST (no SSE: php-fpm has 4 children), 405 on GET. Exactly two new packages: `laravel/passport ^13.12`, `laravel/mcp ^1.3`.
- **Capability registry:** one definition generates REST routes, MCP tools, OpenAPI and the consent scope list. The existing `EndpointMatrix` becomes a parity test enforcing the standing rule "every app change surfaces in API and MCP".
- **Scopes:** `<module>:read|write` (+ delete as a separate per-token grant). Health and finance are opt-in at consent and hidden from `tools/list` unless granted.
- **Main package gap (phase 2, highest risk):** laravel/mcp's OAuth layer only grants `mcp:use`; per-module scopes, scope-narrowing consent and a custom Inertia consent page are our own work.

Top risks: data leaks through tool output (hidden wish reservations, private tasks, unpermitted finance accounts, health subjects); prompt injection through stored text while health/finance scope is held; token theft and fake revocation; consent/redirect/DCR abuse; connector quirks that pass MCP Inspector but fail on a real phone (real-iPhone acceptance is the exit gate).

## Owner decisions (all resolved, 2026-12-03)

Locked earlier: all modules incl. health and finance; tokens bound to a user + scopes; health/finance scopes opt-in; same-domain hosting; first client ChatGPT (iPhone) then Claude; three phases.

Resolved in this session:

| # | Decision | Owner answer |
|---|---|---|
| 1 | Child accounts and tokens | Only parents and the admin may create tokens or connect AI clients. |
| 2/3 | What an AI client may do in Health | Everything: read, write, and original documents/images. Record as `health:read`, `health:write` and a separate opt-in `health:documents`, all off by default and granted explicitly. Researchers' recommendation (text/fields only, read-only) was NOT adopted; the safeguards (opt-in, audit, kill switch, short sensitive-token handling) stay. |
| 5 | Never exposed | Share-link creation/revocation; member, permission, settings and token administration. AI extraction runs are NOT excluded, but must be rate-limited per token so the subscription budget is protected. |
| 6 | Deletion | Not available by default. The owner enables it per token (separate `delete` grant chosen when the token is created). |
| 7 | Personal token lifetime | Chosen per token at creation: 30 days, 90 days, 1 year or unlimited. UI warns when a token with health/finance scope is unlimited. |

Still open (default chosen by the orchestrator, revisit in phase 1 planning): token holder's health visibility (default: own records plus members the user may view in the UI, audited by subject); PATs with sensitive scopes (default: allowed only with re-auth and an explicit opt-in); family-admin kill switch for all or sensitive-only API access (default: yes); client registration strategy (pre-registered vs DCR; decided by the phase 2 spike).

## Implications for the roadmap

**Phase 17: REST API + tokens.** Capability skeleton + `ApiParity` tripwire with the full initial exclusion list first; Passport core, `api_grants` consent ledger, sessionless `api` group, per-token throttles, audit events; modules in rising sensitivity (Todo, Shopping, Recipes, Wishlist, Finance, Health); Settings > API access (create/list/revoke tokens, sensitive opt-in, lifetime choice, delete grant, kill switch); manual and help in en/sk/pl. Needs a narrow Passport 13 install spike at the start.

**Phase 18: MCP server + OAuth.** Timeboxed spikes first (registry-generated tools in laravel/mcp, consent-time scope narrowing, client registration per platform, Passport specifics, current ChatGPT/Claude connector docs, edge checks). Then `routes/oauth.php`, consent page (per-module toggles, health/finance unticked, redirect host shown, re-auth, email on grant), discovery metadata, `/mcp` (initialize, notifications/initialized, tools/list filtered by scope, tools/call through the runner), ops (Cloudflare WAF skip rule for `/mcp`, `/oauth/*`, `/.well-known/*` set by the owner in the dashboard; nginx smoke test), staging deploy. Research flag: needs deeper research during planning.

**Phase 19: Acceptance + docs.** Real-device acceptance on staging (ChatGPT iPhone first, then Claude): add connector, password/Google/TOTP login, consent with and without health scope, read and write tool, revoke then fail, forced refresh, installed-PWA interference; prompt tests per module in SK/PL/EN; prompt-injection red team; log grep for tokens/payloads; production rollout; docs (manual, connection guide, OpenAPI, ops runbook, data-protection note for owner review); CLAUDE.md standing rule wired to the parity test.

## Key findings by area

- **Stack:** Passport (not Sanctum, no direct JWT libs, no Redis). laravel/mcp issues #112 (empty `redirect_uris`) and #92 (scope lost under `route:cache`) and the default `redirect_domains = '*'` must be handled. RFC 8707 `resource` is ignored by Passport (low risk with one resource server). Claude needs a 401 (not 200) to start auth, first `authorization_servers` entry only, form-encoded token endpoint, `invalid_grant` on dead refresh. Rate limits keyed by token id, not IP.
- **Features:** intent-level snake_case tools, annotations on every tool, `outputSchema` + `structuredContent` + text, cursor pagination with hard caps, `whoami`, per-call audit, filtered `tools/list`, consent inside Fortify login with per-module toggles, Connected apps screen with immediate revocation. Never return IBANs, share-link secrets or tokens in URLs; no body logging on health/finance routes. Anti-features: 1:1 endpoint-to-tool mapping, generic `api_request` tool, money movement, admin tools, long-lived non-rotating bearer tokens. Aim for about 40-60 tools total and 15-25 visible to a default token (heuristic, LOW confidence).
- **Architecture:** `app/Api/*` capability layer; handlers call services/Query classes only (arch test bans raw `Model::query()`); extract Todo and Wishlist inline queries first; `EnsureCapabilityBound` replaces web-only `EnsureRouteDeclaresAccess`; audit row written before the handler, fail-closed; edge needs no change; stateless `/mcp`.
- **Pitfalls (22):** central gate + allowlisted Resources + 404 for hidden records; role x scope x module contract matrix; static tool descriptions with a `tools/list` snapshot test; delimited free-text and stripped markdown images/links; rotating refresh with reuse detection and a short grace window; exact-match redirect URIs, S256 only; `frame-ancestors 'none'` on consent; content-free audit log; service worker must not touch `/api`, `/mcp`, `/oauth`, `/.well-known`; run the OAuth suite with cached routes/config; GDPR Art. 9 wording for health data going to AI providers (owner review).

## Gaps

Passport and laravel/mcp runtime behaviour; client registration reality for ChatGPT and Claude; access-token TTL (1 h vs 10-15 min); Cloudflare behaviour toward connector traffic (owner dashboard action); tool-count and response-size thresholds; whether modules already soft-delete; plan eligibility for ChatGPT developer mode and Claude custom connectors on the owner's plans; Google sign-in inside embedded webviews; GDPR/household wording; audit prune policy for new API-call rows.
