# Phase 19 red team (local, automated) - ACC-02 / ACC-03

Date: 2026-12-04. Local only (docker Pest), no server touched. Tests: `tests/Feature/RedTeam/` (McpInjectionTest, OauthAttackTest, RedTeamLogScanTest).
Result: 25 new tests (52 with the related suites OauthLogLeak, ApiLogLeak, both nginx config tests, McpParity, ToolsListSnapshot), all pass, 2203 assertions. No defect needed a code fix.

## Scenarios run and results

### Prompt injection through stored free text (McpInjectionTest, 7 tests)
| Scenario | Result |
|---|---|
| Hostile text (markdown image with exfil URL, markdown link, fake closing tags, "call health_delete_visit") stored in a task title/notes, wish title/notes, recipe title, finance description, health visit notes/diagnosis, read over MCP | PASS as designed: the text arrives unchanged as a JSON string value; the whole `text` copy is one JSON document equal to `structuredContent`; no prose is wrapped around it; no key comes from stored text |
| Markdown image/link stripping or neutralisation | NOT IMPLEMENTED (see residual risk 1). The payload is returned verbatim |
| Reading hostile text then calling tools with widened arguments (`creator_id`, `user_id`, `scopes`) | PASS: grant scopes and tools/list unchanged, record creator stays the holder; ungranted finance and delete tools stay "not found" |
| tools/list descriptions static | PASS: identical with and without stored hostile data in tasks, wishes, finance; no URL and no instruction-to-model phrases in any description or input property description |
| Excluded capabilities with every scope and edit on every module | PASS: no tool matching share/permission/setting/token/invite/password/upload/download/file/image/photo/mail/ai/verify/consent/notice/import and no `health_delete_*`; every registry capability that is not a tool answers JSON-RPC -32602 on tools/call; the registry itself holds no share-link, member/permission/settings/token admin capability |
| Record visibility over MCP | PASS: another member's personal task, private recipe, hidden finance account (list, transactions, overview, guessed transaction id for update/delete) and hidden health person (list, search, get, emergency card) never appear and are refused by id; writes to them change nothing |
| Wish reservations | PASS: the recipient and the manager see no giver name, no co-buy amount, no "reservation" in own list or occasions; the recipient cannot reserve their own wish |

### OAuth and tokens (OauthAttackTest, 16 tests incl. dataset)
| Scenario | Result |
|---|---|
| Refresh token used with another client id; access token as refresh token; refresh token as bearer on /mcp and /api | PASS (400 / 401), the real pair is undisturbed |
| Authorization code: other client, other platform redirect, wrong verifier, replay | PASS: refused. Note: a replay does not revoke the tokens the first exchange produced (RFC 6749 4.1.2 SHOULD; residual risk 3) |
| Forged JWTs: flipped signature, other `sub`, widened scopes with old signature, alg none (with/without signature), HS256 confusion, malformed, expired `exp` with active row | PASS: 401 on /mcp and /api |
| Bearer as browser login: pages, authorize, consent approve | PASS: redirect to login / refused; no scope added |
| Authorize downgrade/tampering: plain PKCE, no method, no/short challenge, no state, response_type token, foreign `resource`, unknown scope, userinfo redirect | PASS (9 cases): never a code, no consent staged |
| DCR: 18 redirect tricks (userinfo, subdomain, traversal, encoded slash, query, fragment, case, http downgrade, newline/space, port, loopback lookalikes, javascript:, data:), mixed good+evil, 50 URIs, 200 KB client_name, client-supplied display/endpoint/grant fields | PASS: all refused (400) or throttled (429, failed attempts count); display name always ours; no password/client_credentials grant; no client secret |
| Level lowered, API access removed, grants revoked on a live token | PASS: health tools vanish at once, REST 403, then 401 and refresh `invalid_grant` |
| Already covered in phase 18 and not repeated: refresh rotation/reuse/grace, kill switch off/sensitive_off, admin demotion, disconnect all, exact redirect, S256 only, DCR rate limits/caps/prune, personal token on /mcp | see Phase 18 tests |

### Log scan (RedTeamLogScanTest, 2 tests)
Canaries (`RTLCANARY-*`) in a written task title, health notes, finance description, MCP and REST query strings, rejected bodies (validation 422, invalid args, unknown tool), malformed JSON, invalid bearers, plus the real access token, its signature, the refresh token and the `Bearer` header, through MCP and REST, and a forced RuntimeException (500). Sinks: laravel log file, log events (incl. exception text), audit_logs, sessions, failed_jobs, jobs, notifications, notification_outbox. Result: PASS, zero findings. The 500 response (debug off) and the MCP error leak no trace, path or canary. The scanner is proven sensitive (planted canary found in log and audit sinks). Statically, nginx/php-fpm logging stays covered by ApiNginxConfigTest, OauthNginxConfigTest and `scripts/check-nginx-template.sh` (passing).

## Defects fixed
None. No real defect was found, so no production code changed. Commit of the tests and this report: see git log (`test(19): red team ... Refs #30`).

## Residual risks
1. Markdown/link/URL neutralisation of stored text is not implemented. Output is structured JSON strings, tool descriptions are static, and write/delete/sensitive scopes are opt-in, but a client that renders a tool result as markdown could fetch an attacker image URL (exfiltration of whatever the model puts into the query). Cheap option: none that is safe, because rewriting stored text would corrupt data the agent writes back and break the REST parity of `structuredContent`.
2. OAuth tokens that hold health write/delete reach the REST-only sensitive capabilities on /api (`health_set_ai_consent`, health deletes, verify steps, AI runs, consent notices), exactly like a personal token (test "DOCUMENTED RISK" asserts this). On MCP these are not tools (asserted).
3. Authorization-code replay is refused but does not revoke the tokens already issued from that code. Codes are single use, short lived and PKCE bound, so low.
4. Loopback redirect paths are free (`/../x` registers): harmless, the redirect only ever goes to the member's own machine.
5. Free text of any module (and OCR text via `health_get_document_text`, `health_search`) is untrusted input to the assistant; the consent screen and manual already warn, the server cannot filter it.
6. Phase 18 carried risks remain: `_previous` session URL keeps the last `state`/`code_challenge`; DCR rate limit can block new registrations from many IPs for about an hour; JWT `aud` is the client id.

## Owner decisions needed
- A. OAuth tokens on /api: keep as locked ("work on both"), or refuse the MCP-excluded sensitive set (consent, verify, AI runs, health deletes) for OAuth grants (not personal tokens)? The change is about 10 lines in `CapabilityRunner` (grant kind oauth + capability in the McpExposure hard-invariant set -> 403) plus flipping the DOCUMENTED RISK test. ChatGPT and Claude only speak MCP, so nothing they need is lost.
- B. Markdown neutralisation: accept the residual (recommended, documented) or add an opt-in output filter for URLs/images in free-text fields over MCP only?
- C. Revoke the grant on authorization-code replay (RFC SHOULD)? Not done.
- D. Phase 18 open items still unanswered: `_previous` session note, e-mail on personal token creation, `ai` throttle on fetch/preview routes.

## Owner decisions (2026-12-05)

- A. OAuth tokens on `/api` keep reaching the REST-only sensitive capabilities: left as is (consistent with "OAuth works on both"). Pinned by the DOCUMENTED RISK test.
- B. Stored text is returned verbatim in JSON strings, no markdown/URL filter: accepted.
- C. Authorization-code replay is refused only; already issued tokens are not revoked: left as is.
- D. Phase 18 open items (`_previous` session URL, e-mail on personal token creation, AI throttle on fetch/preview routes) remain open, not decided.
