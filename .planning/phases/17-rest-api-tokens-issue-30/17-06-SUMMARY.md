---
phase: 17-rest-api-tokens-issue-30
plan: 06
subsystem: api
tags: [runner, audit, kill-switch, errors]
requires: [17-04, 17-05]
provides: [CapabilityRunner, ApiContext, ApiAccess, ApiAccessMode, ApiDenied, AuditIds, api_call audit event]
requirements: [CAP-03, API-03, API-05, TOK-05]
metrics:
  commits: [9859d46, 3f38d46]
---

# Phase 17 Plan 06: CapabilityRunner Summary

One fail-closed runner decides every capability call: sensitive kill switch, token scopes (plus `delete` when destructive), live AccessGate level (primary and secondary modules), validation, audit row, handler. Each refusal has a stable code and its own audit outcome.

## Commits
- 9859d46 audit events, error envelope, AuditIds, kill switch service, labels (task 1)
- 3f38d46 ApiContext, CapabilityRunner, test handlers, provider binding

## Planner decisions implemented
P-14 kill switch (`on|sensitive_off|off`, AppSettings `api_access`, admin only, audited from/to; `off` is for the 17-07 transport). Error envelope and codes as planned. Audit meta: via, token, client, capability, outcome, record, subject, document; group health/finance by module, otherwise security. Effective scopes = token scopes AND grant scopes (`ApiContext::for`).

## Order proof
In `app/Api/CapabilityRunner.php` the allowed-path audit call (`$this->auditCall(..., 'allowed', ...)`, line 78, which calls `AuditEvent::ApiCall` at line 150) precedes `->handle(` (line 82). The only `try` in the file wraps the handler, not the audit. Proven by tests: FakeHandler counts api_call rows when it runs (1), and with FailingAuditLogger the call throws and the handler runs 0 times.

## Tests
`tests/Feature/Api tests/Feature/Audit tests/Unit/Arch tests/Unit/Api`: 209 passed. `pint --test` on the whole repo: PASS (1391 files). Docker project fh1706 removed with `down -v`. Full suite was not run.

## Deviations from Plan
1. **[Rule 3] API error strings live in `lang/{en,sk,pl}/api.php`, not `lang/*.json`.** The JSON files are the vue-i18n bundles; server `__()` reads PHP files (as `mail.php` does). The audit labels (`api_call`, `api_access_changed`) are in `lang/*.json` under `audit.detail` as planned. `lang/*.json` therefore have only the two label additions.
2. **Audit failure surfaces as an exception from `run()`**, not as a 500 body: the runner has no try/catch around the audit call (required). 17-07's transport must render an uncaught exception as `server_error` 500 (add in the API exception handling). The test asserts the throw and zero handler runs.
3. `ApiAccess::set` wraps the setting write and audit in a DB transaction (a failed audit does not leave the mode changed; tested).
4. `ApiContext` is bound scoped to a closure that throws (`unbound()`); the transport sets it with `ApiContext::bind($ctx)` (`app()->instance`). Tests build it directly.
5. Validation errors list `field.rule` keys (e.g. `title.max`), never messages or values. A route param that does not match its declared int/uuid type returns 404 `not_found` with audit outcome `invalid`.
6. Runner result shape: `['status','body','headers','file']` (`file` carries an `ApiFile` for file responses).

## User documentation
No user-visible change yet (no way to reach the API until 17-07/17-08; manual and help come in 17-08/17-10). No `resources/manual/` file touched. SK and PL strings are drafts needing native review: `lang/sk/api.php`, `lang/pl/api.php`, audit labels `api_call` / `api_access_changed` in `lang/sk.json` and `lang/pl.json`.

## Not verified
Audit page rendering of the new labels (only the key presence is tested); the whole-API `off` switch (transport, 17-07); real HTTP behaviour (no transport yet); the full test suite.

## Known Stubs
None.

## Self-Check: PASSED
