# Phase 17: REST API + tokens (issue #30) - Context

**Gathered:** 2026-12-03
**Status:** Ready for planning
**Source:** Owner decisions in interactive session + `.planning/research/SUMMARY.md`

<domain>
## Phase Boundary

One capability layer and a sessionless Bearer-only REST API over all six modules (To-do, Shopping, Recipes, Wishlist, Finance, Health), personal access tokens (Laravel Passport JWT), the token settings UI, audit, rate limits, kill switch, OpenAPI. OAuth, consent screen and `/mcp` belong to phase 18; real-device acceptance and production rollout belong to phase 19. Requirements: CAP-01..04, TOK-01..06, API-01..06.
</domain>

<decisions>
## Implementation Decisions (locked)

- Hosted inside the existing Laravel app under `/api`, same domain, no new container.
- Capability registry (`app/Api/*`): one definition (name, scope, input rules, handler, covers(), annotations) generates REST routes now and MCP tools in phase 18. A single `CapabilityRunner` does: scope check, live `AccessGate` level, validation, audit row written BEFORE the handler (fail-closed), then the handler. Handlers call only services/Query classes taking the `User`; an arch test bans raw `Model::query()`, Request and Inertia inside capabilities. Todo and Wishlist inline queries must be extracted into Query classes first.
- Effective right = token scope AND `api_grants` (not revoked) AND live per-module level AND record-level visibility. Tokens carry scopes only, never levels. Read permissions live from the DB, never from JWT claims.
- Tokens: Laravel Passport ^13 (JWT, DB revocation check per request, `Passport::ignoreRoutes()` with our own named, access-ruled routes if feasible), personal access tokens in this phase. Override the 1-year default TTLs. Keys in env/secret mount (repo is public). One new table `api_grants` (consent/scope ledger and kill-switch state as needed). Hash anything stored.
- Scopes: `<module>:read|write` per module (todo, shopping, recipes, wishlist, finance, health); health additionally `health:documents`; deletion is a separate per-token `delete` grant. Health and finance scopes are OFF by default and granted explicitly. Scope vocabulary is derived from `Module` and never renamed once published.
- Token lifetime chosen by the creator per token: 30 days, 90 days, 1 year or unlimited; the UI warns when a token with health or finance scope is unlimited. ONLY the family admin can create, list and revoke tokens (owner decision 2026-12-03; parents and children cannot, no new per-member permission). Creating a token requires recent re-authentication (existing `access:recent` mechanism) and sends the admin an e-mail about the new token. Health and finance API use does NOT require 2FA on the holder's account (owner decision). A family-admin kill switch disables all API access or only sensitive (health, finance) access, plus a "disconnect all" action (fully wired to connected apps in phase 18).
- Health: everything is allowed for a token that holds the scopes (read, write, original documents) per the owner. Default visibility: own records plus subjects the user may view in the UI, audited by subject id.
- Never exposed: share-link creation/revocation; member, permission, settings and token administration (recorded in `ApiParity::excluded()` with reasons). Deletion only for tokens with the delete grant. AI extraction runs are allowed but rate-limited per token.
- Sessionless `api` middleware group modelled on `shared-link` in `bootstrap/app.php`: no session, cookie, CSRF or Inertia; Bearer only (session cookie rejected), force JSON errors, `no-store`, throttle by token id (stricter for health/finance and AI runs), locale from user. A fail-closed `EnsureCapabilityBound` replaces web-only `EnsureRouteDeclaresAccess` for these routes.
- Audit: reuse the existing audit log with new events and meta keys (`via`, `token`, `client`, `capability`); store ids only, never payloads or tokens; redact Authorization everywhere (nginx and Laravel logs); no body logging on health/finance routes.
- Data minimisation: masked finance accounts (no IBAN), no share-link secrets, wishlist reservations hidden from the recipient exactly as in the UI (404 for hidden records), allowlisted Resources never `toArray()`.
- Tests: `ApiParity` tripwire (every web route name from `EndpointMatrix` is covered by a capability `covers()` or excluded with a reason), registry integrity, `ApiMatrix` (7 roles x scopes), existing Medical/Finance/Wishlist leak suites re-run as an API actor, `ApiArchTest`, sessionless test (no `sessions` row, no Set-Cookie), role x scope x module contract matrix. Run the OAuth/API suite also with cached routes and config.
- Build order inside the phase: (1) narrow Passport install spike; (2) capability skeleton + ApiParity with the FULL initial exclusion list (red tests first); (3) auth core (Passport, api_grants, middleware, audit, throttles, one end-to-end read capability `todo.tasks.list`); (4) modules by rising sensitivity: To-do, Shopping, Recipes, Wishlist, Finance, Health; (5) Settings > API access UI (create/list/revoke, lifetime, delete grant, sensitive opt-in, last used, kill switch), `passport:purge` in the scheduler, manual + help tips in en/sk/pl, OpenAPI export.
- Project rules apply: user documentation rule (manual + contextual help in en/sk/pl, SK/PL drafts for native review), GSD, issue tracking (`Refs #30`; the milestone's final commit carries `Fixes #30`), tests in docker with unique compose project names and `down -v`, endpoint-matrix rows for every named route, Pint.

### Owner decisions after the 17-19 checkpoint (2026-12-04) - these SUPERSEDE earlier text where they differ
- NO provisional exclusions: everything a token's holder may do by permission must be available over the API when the permission/scope is granted (shopping catalog, store images and list e-mail; recipe photos and the recipe AI notice; wishlist images, link previews; finance CSV import; health upload batches and the per-person health AI consent). Only the owner's earlier explicit exclusions stay: creating/revoking share links, and administration of members, permissions, settings and tokens (plus things that are not data capabilities at all: browser/PWA entry points such as the share target, login/session/OAuth endpoints). Every remaining exclusion needs a written reason and is listed in the SUMMARY for the owner.
- Consent/notice acknowledgements (recipe AI notice, health per-person AI consent) become capabilities too, but must be audited as consent events (who/which token/which person) and flagged in the docs as a sensitive action; surface the prompt-injection risk (an agent could acknowledge consent) in the SUMMARY.
- When an admin is demoted (loses the admin role) all of that admin's tokens are revoked automatically (and audited).
- The admin can create tokens for OTHER members, not only for themselves: the token's holder is the chosen member and inherits that member's live per-module levels (effective right = token scope AND the holder's live level AND record visibility). The grant records who created it (created_by) and who holds it; the token list shows both; revocation by any admin; audit rows show holder and creator. Child accounts may be holders (the admin chooses); health/finance scopes still need explicit grant. Update the Settings UI, manual (en/sk/pl) and help tips accordingly.
- API audit rows (`api_call`) are kept 1 year (not 2); add or adjust the prune policy and its test.
- Fix the failing StagingDemoSeedTest "is deterministic" (finance seed amounts differ between two seeds on the same day; probably a date-dependent seed, same class of bug fixed earlier) because it blocks CI.

### Claude's Discretion
- Exact capability naming (`module_verb_object`), pagination format, OpenAPI generation method, token-list UI layout, access-token TTL value (about 1 h prod, short on staging).
</decisions>

<canonical_refs>
## Canonical References

- `.planning/research/SUMMARY.md`, `STACK.md`, `FEATURES.md`, `ARCHITECTURE.md`, `PITFALLS.md`
- `.planning/ROADMAP.md` (Phase 17), `.planning/REQUIREMENTS.md` (v1.2)
- `bootstrap/app.php`, `routes/web.php`, `routes/shared-link.php`, `app/Access/`, `app/Audit*`, `tests/Support/EndpointMatrix/`, `tests/Unit/Arch/`
- GitHub issue #30 (with the decision comments)
</canonical_refs>

<specifics>
## Specific Ideas

Staging acceptance later uses a 2-minute access-token TTL to force refresh. No Gemini work.
</specifics>

<deferred>
## Deferred Ideas

OAuth server, consent page, `/mcp`, connected apps list (phase 18); real-phone acceptance, red team, production rollout, data-protection note (phase 19); MCP Apps/UI, prompts/resources, CIMD, per-person health token restriction, field-level health scopes.
</deferred>
