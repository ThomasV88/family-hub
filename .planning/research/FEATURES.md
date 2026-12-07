# Feature Landscape: API + MCP layer for AI agents (v1.2)

**Domain:** Token-secured REST API and remote MCP server on top of an existing multi-module family app
**Researched:** 2026-12-03
**Scope:** Only what the API/MCP layer needs. Existing modules (todo, wishlist, finance, medical, shopping, recipes, settings) are dependencies, not deliverables.
**Overall confidence:** MEDIUM-HIGH (platform rules from official docs; tool-count and agent-degradation numbers are community guidance, LOW)

## Platform facts that constrain the design (sourced)

| Fact | ChatGPT | Claude | Source / confidence |
|---|---|---|---|
| Transport | Streamable HTTP, stable public HTTPS endpoint, typically `/mcp` | Streamable HTTP (legacy SSE being deprecated); HTTPS port 443 only; connections come from Anthropic egress `160.79.104.0/21` | developers.openai.com/apps-sdk/build/mcp-server; claude.com/docs/connectors/building (HIGH) |
| Auth | OAuth 2.1, auth code + PKCE `S256` (must be advertised in `code_challenge_methods_supported`, else unsupported); protected resource metadata at `/.well-known/oauth-protected-resource` or via `WWW-Authenticate` on 401; verify signature, issuer, audience, expiry, scopes on every request; no client_credentials | OAuth 2.0 with DCR or CIMD (also Anthropic-held or user-entered client); PKCE S256 always sent; 401 with `WWW-Authenticate: Bearer resource_metadata=...` is REQUIRED (ignored on 200); uses only first entry of `authorization_servers`; no client_credentials | developers.openai.com/apps-sdk/build/auth; claude.com/docs/connectors/building/authentication (HIGH) |
| Client registration | CIMD preferred, DCR (registers once per connection), or predefined client | DCR (registers a new client every fresh connection), CIMD (needs `client_id_metadata_document_supported: true` AND `none` in `token_endpoint_auth_methods_supported`), or user-entered client id/secret | same (HIGH) |
| Redirect URIs | `https://chatgpt.com/connector_platform_oauth_redirect` (stable, needs `iss` in all auth responses and `authorization_response_iss_parameter_supported: true`) or `https://chatgpt.com/connector/oauth/{callback_id}`; allowlist exactly what the connector page shows | `https://claude.ai/api/mcp/auth_callback` (web, Desktop, mobile, Cowork); Claude Code uses loopback `http://localhost/callback` / `127.0.0.1` with port ignored | same (HIGH) |
| `resource` parameter | Must be echoed through the flow; token `aud`/`resource` must match the server | `resource` in metadata must equal the MCP URL exactly as entered | same (HIGH) |
| Token refresh | Not detailed | Refresh reactively on 401 and 5 min before expiry; `invalid_grant` on dead refresh token; rotate refresh tokens for public clients; `/token` must accept `application/x-www-form-urlencoded`; adds `offline_access` if listed in `scopes_supported` | Claude auth doc (HIGH) |
| Endpoint latency | Not stated | Discovery/registration/token 10 s; refresh 30 s | Claude auth doc (HIGH) |
| Tool annotations | `readOnlyHint` only if it cannot change state; `destructiveHint` true if irreversible/hard to reverse; `openWorldHint` true for public internet, false for bounded private account. Annotations guide confirmations but do not replace server-side checks | Every tool needs `title` plus `readOnlyHint: true` or `destructiveHint: true`; Claude uses them to decide on confirmation; read-only tools can run without per-call confirmation. Directory-review rule (not binding for a custom connector, but a good bar): read and write must be separate tools, never a catch-all `method` param | OpenAI mcp-server + optimize-metadata pages; Claude review-criteria (HIGH) |
| Tool name | Pair domain + action, e.g. `calendar.create_event`; descriptions start "Use this when..." and state exclusions | Names <= 64 chars; descriptions must describe behaviour, not instruct Claude (prompt-injection patterns get rejected) | same (HIGH) |
| Result size | Not specified; "keep results concise" | ~150,000 characters on claude.ai/Desktop; 25,000 tokens in Claude Code (`MAX_MCP_OUTPUT_TOKENS`) | Claude building page (HIGH) |
| Call timeout | Not specified | 240 s on claude.ai/Desktop | Claude building page (HIGH) |
| Tool-count limit | Not specified; "focused tools, one user goal each" | Not specified | Both docs silent (HIGH that no number is documented; agent degradation numbers below are LOW) |
| structuredContent | Return concise data with stable ids; declare `outputSchema`; use `content` for text for the model, `_meta` for client-only data; no secrets/unnecessary personal data | Text and image results supported | OpenAI mcp-server; MCP spec 2025-11-25 tools page (HIGH) |
| Resources / prompts / sampling | UI optional | Tools, prompts, resources supported; NOT resource subscriptions, sampling, draft capabilities | Claude building page (HIGH) |
| UI resources | Optional, after tools work; versioned resource ids; CSP-allowed origins | MCP Apps optional; Team/Enterprise owners can disable interactive tool calls | both (HIGH) |
| Research mode / always-allow | n/a | In Research Claude may call connector tools without further approval, and users can set "Allow always" per tool, so write tools are reachable without a prompt | support.claude.com custom connectors article (HIGH) |
| Human in the loop | MCP spec: SHOULD have human able to deny invocations; servers MUST validate inputs, enforce access control, rate limit, sanitise output; tool failures reported as `isError: true` with actionable text, protocol errors as JSON-RPC errors | same | modelcontextprotocol.io spec 2025-11-25 (HIGH) |

Key implication: both platforms can run a tool without a confirmation step (read-only hint, "Allow always", Research). The server must therefore treat its own scope check, rate limit and audit as the only guaranteed controls.

## (a) Tool catalogue

### Table stakes

| Feature | Why expected | Complexity | Notes / dependencies |
|---|---|---|---|
| Streamable HTTP endpoint with `initialize`, `notifications/initialized`, `tools/list`, `tools/call`; declare `tools` capability | Minimum for both clients | Low-Med | Laravel route + JSON-RPC dispatcher (or official PHP SDK / laravel/mcp; verify in STACK) |
| Intent-level tools, one user goal each, verb-first snake_case names with module prefix (`todo_create_task`, `finance_list_transactions`) | OpenAI: focused tools; Claude: <= 64 chars | Low | Name regex `[A-Za-z0-9_.-]`; avoid dots for max client compatibility (LOW) |
| Separate read and write tools; create/update/delete split | Claude review rule; annotation accuracy | Low | Never an `api_request`-style generic tool |
| Annotations on every tool: `title`, `readOnlyHint`, `destructiveHint` (true for delete / overwrite / anything irreversible), `openWorldHint: false` (all data is a bounded private account; except tools that fetch external URLs, e.g. wishlist link preview, which must be `true` or not exposed) | Both platforms use them for confirmation | Low | Annotations are advisory; never rely on them for security |
| `inputSchema` with per-argument descriptions, enums, formats, `additionalProperties: false`; server-side validation using the same rules as the app | MCP spec MUST validate | Low-Med | Reuse Laravel FormRequest/validation to avoid a second rule set |
| `outputSchema` + `structuredContent` AND the same JSON serialised in a `text` content block | Spec says SHOULD include text for back-compat; OpenAI wants schema | Med | Keep text compact; structured is the contract |
| Validation and business errors returned as `isError: true` with actionable message (which field, allowed values); not-permitted returned as a clear "not allowed for this token" error | Spec: models self-correct from tool errors | Low | Avoid leaking existence of forbidden records: same message for "not found" and "no permission" |
| Pagination: opaque cursor, default page 25-50, hard max (e.g. 100), `has_more` + `next_cursor`, stable sort | Responses must stay far under ~150k chars; agents loop | Med | Cursor = keyset on (sort key, id); also `limit` argument. Note `tools/list` pagination exists in spec but catalogue should be small enough to fit one page |
| Stable ids in every result and filters by id, date range, status, person, account | Lets agents chain calls | Low | Use public ids (ULID/UUID) not sequential ids if the app has them |
| Server-side permission check on every call = intersection of (user's module permission) and (token scope) | Locked decision | Med | Reuse existing policy layer; do not re-implement. Row-level rules (hidden wishlist reservations, personal tasks) must apply identically |
| Rate limiting per token with 429 + `retry-after`, plus a stricter limit on write tools | MCP spec MUST rate limit | Low | Laravel RateLimiter keyed by token id |
| Audit log entry for every tool/endpoint call: token id, user, client, tool, module, read/write, outcome, args summary (not payloads of health/finance) | Locked decision | Med | Existing audit module in Settings; extend with token_id and channel (api/mcp) |
| Date/time and money conventions in descriptions: ISO 8601 with timezone, amounts as integer minor units + currency or decimal string, family locale; one `get_context`/`whoami` tool | Prevents the most common agent errors | Low | `whoami` returns user, family, locale, timezone, granted scopes, enabled modules (so the agent knows what it may do) |
| Tool list is filtered per token: only tools whose scope is granted appear in `tools/list` | Fewer tools = better agent accuracy; avoids tempting calls that fail; also hides existence of finance/health | Med | Requires `listChanged` only if scopes can change mid-session (they cannot without re-consent; skip it) |
| Descriptions that state behaviour and exclusions, never instructions to the model | Claude rejects injection-like descriptions; also a real risk | Low | Review all strings |
| Output sanitisation: user-authored text (task titles, notes, recipe text, transaction memos, medical notes) is untrusted and can contain prompt injection | MCP spec: sanitise outputs | Med | Wrap free text in clearly delimited fields; never put free text in `title`/description of tools; consider a short note in tool description that free-text fields are user data |

### Differentiators

| Feature | Value | Complexity | Notes |
|---|---|---|---|
| Idempotency for creates: optional `client_request_id` (or `Idempotency-Key` header in REST) stored per token for 24 h; replay returns the original result | Agents retry on timeouts (Claude 240 s) and double-create tasks/transactions | Med | Table `api_idempotency(token_id, key, request_hash, response)`; critical for finance create and CSV import |
| Two-step destructive pattern: `*_delete` returns a preview + short-lived `confirmation_token`; second call with token executes; or require explicit `confirm: true` plus `destructiveHint` | Both clients may skip prompts (Allow always, Research) | Med | Apply to deletes, bulk operations, and anything touching finance/health. Alternatively soft-delete with undo tool (`restore_*`), which is cheaper and friendlier |
| Soft delete / undo window for agent-initiated deletes, shown in the app | Safety net for mistaken agent actions | Med | Depends on whether existing modules already soft-delete (check) |
| Compact "summary" read tools (`finance_get_month_summary`, `todo_get_overview`, `shopping_get_list`) alongside list tools | Fewer calls, less context | Med | Aggregation done server-side; prefer these for finance over raw transaction dumps |
| Batch-friendly tools for naturally plural actions (add many shopping items, complete several tasks) with per-item results | Reduces call count | Med | Cap batch size (e.g. 50); per-item error array; idempotent |
| `dry_run`/`preview` flag for imports (CSV import) | Review before write | Med | Mirrors the app's review-before-save philosophy |
| MCP prompts (e.g. "weekly family plan") and resources for read-only reference data (categories list, members list) | Claude supports prompts/resources | Low-Med | Optional; ChatGPT support unverified (LOW). Do not rely on them for core flows |
| Markdown/short text summary in the `text` block (human-readable) in addition to JSON | Better chat answers for models that read only text | Low | Keep short; do not duplicate large payloads |
| Per-tool `_meta`/title localisation in SK/PL/EN | App is trilingual | Low | Descriptions stay English; data (names) stay in user language |
| Same service layer powers REST, MCP and UI (one action class per use case) | Satisfies the standing rule "every app change must surface in API and MCP" | Med | Strongly recommended architecture; add a test that fails when a module action lacks an API/MCP counterpart |
| OpenAPI document for REST (generated) and a tool-catalogue snapshot test | Drift prevention, partial gating for the standing rule | Med | Scribe/Scramble style generators (verify) |
| UI resources / MCP Apps (e.g. shopping list widget in ChatGPT) | Nicer UX | High | Defer; both platforms say UI is optional and after tools work |

### Anti-features (tools)

| Anti-feature | Why avoid | Instead |
|---|---|---|
| One tool per REST endpoint (mechanical 1:1 mapping, 100+ tools) | Agents pick wrong tools and context bloats; no platform documents a hard cap, but community guidance is to stay in low tens (LOW) | Aim for roughly 40-60 tools across all modules at full scope, ~15-25 visible for a default token (no health/finance); collapse per-field setters into one `update_*` with partial fields |
| Generic `api_request`/`run_query` tool, or one tool with `action`/`method` mode | Claude review rejects; defeats annotations and scoping | Separate purpose-built tools |
| Returning whole records with every field and unbounded lists | Size limits (~150k chars; 25k tokens in Claude Code), cost, leakage | Field projection: default compact fields, `include=` for extras, hard page caps |
| Relying on annotations or the client's confirmation dialog for safety | Annotations are untrusted and prompts can be bypassed (Allow always, Research) | Server-side scopes, rate limits, idempotency, soft delete |
| Tools that move money or execute payments | Claude directory forbids money-transfer connectors; out of product scope anyway | Record-keeping only |
| Tools that expose OAuth token management, member admin, permission editing, token creation | An agent must not escalate its own privileges | Admin actions (members, permission matrix, tokens, AI agent settings) remain UI-only; maybe read-only `whoami` |
| Tools exposing the AI/CLI backend (run OCR, change agent order, login health) | Hands subscription-backed compute to an external agent | UI-only |
| Free-form instructions in descriptions ("always call X first") | Reviewed as injection; brittle | Put sequencing hints in neutral behavioural text or in MCP prompts |
| Secrets or tokens in query strings | MCP auth spec forbids | Authorization header only |
| `tools/list` pagination as a workaround for a huge catalogue | Does not reduce model context | Reduce the catalogue |

### Suggested catalogue shape (for requirements)

| Module | Read tools | Write tools | Destructive |
|---|---|---|---|
| Context | `whoami` | - | - |
| To-do | `todo_list_tasks`, `todo_get_task` | `todo_create_task`, `todo_update_task`, `todo_complete_task` | `todo_delete_task` |
| Wishlist | `wishlist_list`, `wishlist_get_item` (reservation info never shown to recipient, same rule as UI) | `wishlist_add_item`, `wishlist_update_item`, `wishlist_reserve_item`, `wishlist_unreserve_item` | `wishlist_delete_item` |
| Shopping | `shopping_list_lists`, `shopping_get_list` | `shopping_add_items`, `shopping_check_items`, `shopping_create_list` | `shopping_delete_list`, public share link create/revoke needs `destructiveHint` consideration (exposes data publicly): consider excluding share-link creation |
| Recipes | `recipes_list`, `recipes_get` | `recipes_create`, `recipes_update` | `recipes_delete` |
| Finance (opt-in scope) | `finance_list_accounts` (masked), `finance_list_transactions`, `finance_get_budgets`, `finance_get_month_summary` | `finance_add_transaction`, `finance_update_transaction`, `finance_set_budget`, `finance_import_csv` (preview then commit) | `finance_delete_transaction` |
| Health (opt-in scope) | `health_list_people`, `health_list_visits`, `health_list_medications`, `health_get_document_summary` (extracted fields only) | `health_add_visit`, `health_add_medication`, `health_update_*` | `health_delete_*` |
| Audit | none (own token usage is visible in UI) | - | - |

## (b) Consent and connection UX, token management

### Table stakes

| Feature | Why expected | Complexity | Notes / dependencies |
|---|---|---|---|
| OAuth consent screen shown inside the existing app login (Fortify, incl. 2FA/Google) after the user signs in: shows client name, redirect URI hostname, the signed-in user, and a checkbox list of scopes | MCP authorization spec requires showing the redirect URI host; Claude asks scopes be reviewed | Med | Depends on existing auth; consent must work for password, Google and TOTP users |
| Scopes presented per module with read / write toggles: To-do, Wishlist, Shopping, Recipes, Finance, Health (read, write each); health and finance unchecked by default with an extra explanation and a separate explicit confirmation | Locked decision | Med | Scope set stored on the grant, intersected with user's current permission at call time; scope the user does not hold in the app is not offered |
| Scope strings in OAuth metadata (`scopes_supported`), requested scope honoured; client may request less than offered; consent can narrow | Claude reads `scopes_supported` or `scope` on 401; ChatGPT lists `scopes_supported` | Med | Names like `todo:read`, `todo:write`, `finance:read`; `offline_access` for refresh |
| "Connected apps" / "AI access" screen in Settings: per grant: client name (ChatGPT, Claude), platform, created, last used (time + tool), granted scopes, status, expiry; actions: revoke, (edit scopes = revoke and reconnect) | Locked decision (list, scopes, last used, revoke) | Med | Each user sees only their own; admin may list/revoke all tokens for family (optional, differentiator) |
| Revocation takes effect immediately for access and refresh tokens (server checks a token record on every call, or short-lived JWT plus revocation list) | A JWT alone is not revocable; both clients refresh on 401 so revocation surfaces as a reconnect prompt | Med-High | Decision to flag: JWT access tokens (milestone text) must be short (5-15 min) with DB-backed refresh tokens, or checked against a revocation table per call; return `invalid_grant` on dead refresh token (Claude requirement) |
| Refresh token rotation with reuse detection | OAuth 2.1 for public clients; Claude doc says rotate | Med | Revoke the whole grant family on reuse |
| Separate OAuth clients and callback URLs per platform (ChatGPT, Claude web/mobile, Claude Code loopback) and exact redirect-URI matching | Milestone requirement; documented URIs above | Med | Support DCR and CIMD or predefined clients; DCR on Claude creates a client per connection, so garbage-collect unused dynamic clients and rate limit `/register` |
| Discovery: protected resource metadata (RFC 9728), authorization server metadata (RFC 8414) with `S256`, `registration_endpoint`, `token_endpoint_auth_methods_supported` including `none`, `client_id_metadata_document_supported`, `authorization_response_iss_parameter_supported` with `iss` on every response; 401 with `WWW-Authenticate: Bearer resource_metadata=` | Both platforms break without it; Claude ignores header on 200 | Med | `resource` echo and `aud` validation; first `authorization_servers` entry is the only one used |
| Token endpoint accepts form-encoded bodies, answers in < 10 s | Claude requirement | Low | Laravel framework default JSON parsing trap |
| Audit view of token activity: filter by token, time, module, outcome | Locked decision "audit every use" | Med | Extend existing audit screen; keep metadata only for health/finance |
| Notification when a new connection is created (email/in-app) | Early detection of rogue grants | Low | Uses existing mail (Stalwart) |
| Expiry: refresh grants expire after inactivity (e.g. 30-90 days) and absolute lifetime; health/finance grants shorter | Limits blast radius | Low-Med | Configurable constant, shown on the screen |

### Differentiators

| Feature | Value | Complexity | Notes |
|---|---|---|---|
| Read-only preset / "Safe" preset on the consent screen (everything non-sensitive, read+write; sensitive off) | Faster for non-technical family members | Low | Presets over the same scope list |
| Per-token rate and daily write caps visible and adjustable by the user | Controls runaway agents | Med | |
| Per-grant "pause" (disable without losing the grant) | Handy vs full revoke | Low | |
| Re-consent step-up for sensitive scopes: require recent password/TOTP at consent time for health and finance | Strong protection against consent phishing | Med | Fortify re-auth; the 2FA prompt already exists |
| Family admin policy: switch to disallow API access for health/finance for all or specific members, or disable the feature entirely | Extended-family model, children | Med | Combine with permission matrix; child accounts default no-API |
| Activity feed "what the agent changed" with one-click undo of recent agent writes | Trust | High | Needs per-entity revisions; defer |
| Personal access tokens (manually created, copy once, for scripts and ChatGPT/Claude "static header" cases) | Claude `static_headers` is beta for limited orgs and shared per org, so not suitable here; ChatGPT needs OAuth | Med | Probably skip for v1.2: OAuth covers both targets; PATs add a second auth path to secure. Decide in requirements (recommend defer) |
| Test-connection helper page with the exact URLs and per-platform setup steps (SK/PL/EN) | Reduces setup friction on iPhone | Low | Also meets user-manual rule (manual topic + help tips in 3 languages) |
| mTLS check of ChatGPT client certificate | Documented option for ChatGPT | Med | Optional hardening; not available for Claude |

### Anti-features (consent/tokens)

| Anti-feature | Why avoid | Instead |
|---|---|---|
| Health/finance scopes pre-ticked or bundled into an "all access" button | Violates locked decision | Separate, unchecked by default, with warning text |
| Long-lived non-rotating bearer tokens in a text field | Cannot be scoped to client, hard to revoke, leaked in chats | OAuth with short access tokens and rotating refresh |
| Tokens in URL or query string | MCP auth spec prohibits | Authorization header |
| Letting an agent create or widen tokens/scopes (self-escalation) | Privilege escalation | Consent only in the browser UI, session-authenticated |
| Machine-to-machine `client_credentials` grant | Not supported by ChatGPT or Claude; no user binding | Authorization code + PKCE |
| Sharing one org-wide static credential for all family members (Claude `static_headers`) | Not tied to a user, loses per-member permissions | Per-user OAuth |
| Implicit grant, no-PKCE or `plain` PKCE | OAuth 2.1 | S256 only |
| Showing raw token values again after creation | Leak risk | Never store plaintext; hash refresh tokens |

## (d) Data minimisation for sensitive modules

Principle: the agent gets the least data that serves the task; the token scope is a ceiling, not a license to dump. Both OpenAI and the MCP spec say: no secrets, tokens or unnecessary personal data in results; Claude review says "don't return a full database dump when a summary was requested".

### Table stakes

| Rule | Detail | Complexity |
|---|---|---|
| Never return raw medical document files (PDF/image bytes, base64 images, or signed download URLs) through API or MCP | Claude supports image results and file transfers (beta); do not use them for medical files. Raw files can contain far more PII than the task needs and flow to a third-party model provider | Low (just do not build) |
| Medical documents exposed only as metadata (title, date, type, linked visit) and, for read scope, the already-extracted structured fields; document free-text OCR output behind an additional narrower scope or excluded in v1 | Smallest useful set; matches app's review-before-save | Med |
| Bank account numbers/IBANs, card numbers, login/import credentials: never returned; accounts shown as name, currency, balance and an optional last-4 mask | Agents do not need full identifiers | Low |
| No counterparty full account number from CSV import; strip raw imported rows and original bank file from outputs | CSV row may contain IBANs and references | Low-Med |
| Hide fields that the UI hides: wishlist reservations from the recipient, personal tasks of others, other members' private data | Same policy layer | Med |
| No secrets in any output: OAuth tokens, AI CLI auth, session data, share-link secrets, uploads storage paths | | Low |
| Public shopping share links: do not let an agent mint or reveal them by default (they bypass auth) | Link is a bearer credential | Low |
| Audit stores who/what/when and ids, not the payload of health/finance results | Avoid a second copy of sensitive data in logs (pino/Laravel logs too) | Low |
| Do not log request/response bodies for health/finance routes at the proxy or app level | | Low |
| Health and finance tools absent from `tools/list` unless scope granted | Visibility itself leaks | Med |
| Tell users in consent that data leaves the server to the AI provider (OpenAI/Anthropic) under their own account terms | Privacy honesty; the app cannot control provider retention/training | Low |

### Differentiators

| Feature | Value | Complexity |
|---|---|---|
| Field-level scopes inside health: `health:read` (visits, medications, allergies, vaccinations) separate from `health:documents` (extracted document text) | Granular consent | Med |
| Finance read returns aggregates by default; raw transaction list requires explicit date range and cap (e.g. 200) | Limits dump size | Low |
| Per-person restriction: a health token limited to chosen family members (e.g. the user and children, not the grandparent) | Matches per-person medical records | Med-High |
| Redaction of free-text notes (strip long free text unless `include_notes=true`) | Notes are the main injection and PII vector | Low-Med |
| Sensitive-call alerts (notify owner when a health/finance token is used, with a daily digest) | Detect abuse | Med |
| Exports for doctors stay UI-only; no "export all medical data" tool | Existing medical-export feature is exactly the dump to avoid exposing | Low (do not build) |

### Anti-features (data)

| Anti-feature | Why avoid |
|---|---|
| Returning documents as MCP `image`/`resource` blobs or file-transfer downloads | Bulk exfiltration of the most sensitive data; send nothing the task does not need |
| "Export all" or full-table dump tools for finance/health | Same |
| Letting agent trigger server-side AI OCR on documents | Hands compute and data to an external agent; app's OCR requires explicit per-document user action with review |
| Exposing the audit log of other users via MCP | Admin-only, UI |
| Returning internal ids of private records for people the user cannot see | Information leak |

## Feature dependencies

```
Existing auth (Fortify, Google, TOTP)  -> OAuth consent screen
Existing permission policy layer       -> scope intersection in API + MCP (single service layer)
Existing audit module                  -> token/tool audit (add token_id, channel, tool)
Discovery metadata + OAuth server      -> ChatGPT and Claude connection (both need 401 + metadata)
OAuth server + token store (hashed)    -> revocation, last used, token management screen
Service/action layer shared by UI/API/MCP -> standing rule (every change surfaces in API/MCP)
Idempotency store                      -> safe finance create/import by agents
Rate limiter per token                 -> MCP spec MUST; protects worker/DB
Tool scope filtering in tools/list     -> health/finance invisible unless granted
User manual + help tips (SK/PL/EN)     -> new "AI access" Settings section, connection guide (project rule)
Edge nginx: /mcp, /api, /oauth, /.well-known routing, no buffering of SSE/streaming, Cloudflare allows Anthropic and OpenAI IPs
```

## MVP recommendation

Prioritise (v1.2 phases in this order):
1. OAuth 2.1 server and discovery (PKCE S256, DCR + CIMD, refresh rotation, revocable grants, consent screen with module scopes, sensitive scopes off by default) - everything else depends on it, and both platforms fail early without correct 401/metadata.
2. Shared action layer + REST `/api` for low-risk modules (to-do, shopping, recipes, wishlist) with scope + policy enforcement, pagination, rate limit, audit.
3. MCP `/mcp` over the same layer for those modules; annotations, outputSchema + structuredContent + text; test on ChatGPT iPhone (first acceptance) then Claude.
4. Token management screen (connected apps, last used, scopes, revoke) and audit view.
5. Finance and health scopes and tools with data-minimisation rules, step-up re-auth at consent, idempotency, soft-delete/confirmation for destructive actions. Ship after low-risk modules are proven on both clients.

Defer: MCP Apps/UI resources, personal access tokens, per-person health restriction, activity undo feed, Gemini.

## Research flags

- Phase for OAuth server: needs deeper research (Laravel Passport vs Sanctum vs hand-rolled vs league/oauth2-server for DCR, CIMD, RFC 8707 `resource`, `iss` parameter, JWT with revocation; STACK owns this).
- Phase for MCP transport in Laravel: check official PHP/Laravel MCP SDK support for Streamable HTTP, `outputSchema`, annotations; stateless mode is enough.
- ChatGPT specifics (developer mode connector setup on iPhone, whether a write-tool confirmation is shown, tool-count behaviour): official docs are silent, validate empirically on the real phone.
- Tool-count degradation: no official figure; treat the 40-60 total / ~25 per default token as a heuristic (LOW) and verify with agent test prompts.

## Confidence

| Area | Confidence | Notes |
|---|---|---|
| Platform auth/redirect/limits | HIGH | Official OpenAI and Anthropic docs fetched 2026-12-03 |
| Tool annotations / structuredContent | HIGH | OpenAI Apps SDK, MCP spec 2025-11-25, Claude review criteria |
| ChatGPT response-size and tool-count limits | LOW | Not documented in pages read |
| Tool-count degradation numbers | LOW | Community heuristics, no source cited |
| Consent/token management patterns | MEDIUM | Standard OAuth practice and MCP authorization spec; no single official UX spec |
| Data-minimisation rules | MEDIUM | Derived from OpenAI/Claude guidance and project privacy constraints; project-specific judgment |

## Sources

- https://developers.openai.com/apps-sdk/build/mcp-server (transport, annotations, structuredContent, UI; HIGH)
- https://developers.openai.com/apps-sdk/build/auth (OAuth, PKCE, CIMD/DCR, redirect URIs, resource, mTLS; HIGH)
- https://developers.openai.com/apps-sdk/guides/optimize-metadata (naming, descriptions, annotations; HIGH)
- https://claude.com/docs/connectors/building (transport, size ~150,000 chars, 240 s timeout, unsupported MCP features; HIGH)
- https://claude.com/docs/connectors/building/authentication (auth types, DCR/CIMD, callback URLs, refresh, latency; HIGH)
- https://claude.com/docs/connectors/building/review-criteria (separate read/write tools, annotations, 64-char names, no money transfer; HIGH)
- https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp (custom connector behaviour, Allow always, Research; HIGH)
- https://modelcontextprotocol.io/specification/2025-11-25/server/tools (tool fields, structuredContent, isError, security; HIGH)
- Not reachable: support.claude.com article 11503834 (404); Claude Code MCP docs not read (MAX_MCP_OUTPUT_TOKENS taken from the building page)
