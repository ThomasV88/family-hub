---
phase: 17-rest-api-tokens-issue-30
plan: 15
subsystem: api
tags: [api, finance, privacy, sensitive-throttle]
requires: [17-11, 17-12, 17-13]
provides:
  - 20 Finance capabilities (5 reads, 15 writes), all `sensitive` throttle
  - masked AccountResource and allowlisted Transaction/Category/Budget/Recurring/Overview resources
  - Finance leak suite replayed as API actor (FinancePrivacy::apiSurfaces/captureApi, FinanceApiLeakTest)
key-files:
  created:
    - app/Api/Capabilities/Finance/*.php (FinanceCapabilities, FinanceForm, FinanceView, one handler per capability)
    - app/Api/Resources/Finance/{Account,Transaction,Category,Budget,Recurring,Overview}Resource.php
    - tests/Support/EndpointMatrix/api-finance.php
    - tests/Feature/Api/Modules/FinanceApiTest.php, FinanceApiLeakTest.php
  modified:
    - app/Api/Parity/finance.php (pending list empty; import wizard stays excluded)
    - tests/Unit/Arch/FinancePrivacyArchTest.php (two Api namespaces added to both allowlists)
    - tests/Support/FinancePrivacy.php (additive: apiSurfaces, captureApi)
commits: [0273e076, dceab50d, 5edeeb43]
completed: 2026-12-03
---

# Phase 17 Plan 15: Finance capabilities Summary

Finance over the REST API on top of the existing Finance Queries and services with the acting user's Viewer. Visibility is the web's account membership: hidden accounts and their records are 404 on every read and write, accounts are masked, finance scopes are sensitive (60/min per token, admin kill switch).

## Behaviour
- Reads: overview (month, account), accounts (id, name, type, currency, balance minor), transactions (web filters and paging), categories, recurring (items, calendar, overdue, next 30, still to pay). `?account=` of a hidden account is 404, same as unknown (the web answers 403 there).
- Writes: transactions (income, expense, transfer), categories, budgets, recurring payments, bills record/match/unmatch. Deletes (transaction, category, budget, recurring) need the delete grant.
- Write input runs through the web FormRequests via `FinanceForm` (built in memory, bound to a throwaway route), so amount parsing, account/category resolution, cross-field checks and hidden-equals-unknown are the web's own code, not copies. Validation errors come out as `field.message_key` (for example `amount.error.amount`).
- No account has an IBAN or number column in this app; AccountResource is an allowlist of five fields and tests grep every finance response for `iban`, `account_number` and an IBAN-shaped pattern.
- Finance tokens work only with explicit `finance:*` scopes (no implication from other scopes; tested with a todo token -> insufficient_scope).

## Deviations from Plan
1. **One handler class per capability** (the runner resolves a handler with no capability name), plus helpers `FinanceForm` and `FinanceView`; files differ from the plan's FinanceReads/TransactionWrites/... grouping. Same coverage, 20 capabilities.
2. **Bill routes**: the web path has a `{date}` segment, but the generated routes only support `int`/`uuid` params and the runner drops undeclared ones. Bills are `POST finance/recurring/{recurring}/bills/{record|match|unmatch}` with `due_date` (YYYY-MM-DD) in the body; unmatch is POST (web: DELETE). Avoided editing the shared runner/route generator while 17-14 runs in parallel.
3. **Transfer create** answers 201 with the transfer's own fields (kind, from/to account ids, amount, currency, booked_on) and no id: `TransactionWriter::createTransfer` returns void and the two legs have no single id. Recurring create finds the new item as the newest of that name on the account (RecurringWriter::create returns void).
4. **Hidden account filter is 404** (web: 403), as the plan's "hidden = 404" requires.
5. **Capability rules are shape checks only**; they must be plain data (no closures) and `validated()` drops undeclared keys, so every accepted key is declared, immutable ones (`account_id`, `kind`, ... on PATCH) as `prohibited` (422, like the web "immutable" error).
6. No "finance pending list" work beyond emptying `pending` in the parity file.
7. Plan asked to "seed accounts with IBANs": the schema has no IBAN column, so the test asserts the exact five-key account shape plus the pattern/word greps instead.

## Verification
- tests/Feature/Api + tests/Feature/Access + tests/Feature/Finance + tests/Unit/Arch + tests/Unit/Api (run 1): 846 passed, 2 failed; both failures are the parallel Wishlist plan (EndpointMatrixTest "matrix row for every named route" lists `api.wishlist_*`).
- Same set without Finance dir (run 2): 668 passed, 1 failed: ApiMatrixTest for `wishlist_set_member_dates` (Wishlist, not mine). All 20 finance rows and finance capabilities pass in ApiMatrixTest and EndpointMatrixTest.
- FinanceApiTest 11 tests, FinanceApiLeakTest 5 tests (differential before/after hidden data on 18+ API read URLs, canary and hidden-id scan, 404 parity on 9 id capabilities plus 3 account filters, `unscopedReads` over all API reads, `assertScopedMutations` over all 15 writes with the same category exemption as the web suite) all pass.
- Pint over the whole repo: PASS (1543 files). Docker project fh1715, `down -v` after each run.
- Not verified: full test suite (by instruction); Slovak/Polish (no UI text added); real HTTP client against a deployed server.

## User documentation
No web UI change; API documented in 17-19. No `resources/manual` files touched.

## Known Stubs
None.

## Threat flags
None new. T-17-53 (masked resource, grep tests), T-17-54 (Queries with Viewer, leak test), T-17-55 (sensitive throttle 61st call 429, kill switch test, per-call audit), T-17-56 (delete grant tests, matrix rows) mitigated.

## Self-Check: PASSED
Commits 0273e076, dceab50d, 5edeeb43 exist; all listed files exist.
