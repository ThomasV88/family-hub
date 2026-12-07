# Phase 17 Plan 21: Deterministic staging finance seed Summary

Finance demo amounts now come from a keyed SHA-256 helper instead of the global `mt_rand()` stream, so two seeds on one day are identical.

## Root cause

Reproduced with the new test: 3 of 5 frozen dates failed on the first run, 5 of 5 on the second (the failing dates were not stable between runs; the 2026-12-04 case passed once). The first differing row was always a late month (Aug 2026 to Dec 2026), at a different place each run. A temporary fingerprint log (a `mt_rand()` draw after each step of `txn()`, since removed) showed the two runs identical until one point, then shifted by an extra or missing draw. The point was always between two consecutive `txn()` calls in the month loop, where the seeder code itself draws nothing. Neither `Str::uuid7()` (checked in isolation: it does not touch `mt_rand`) nor anything in `app/` or `database/` calls `mt_rand`, `shuffle` or `array_rand`.

So something outside the seeder consumes the shared stream at a timing-dependent moment. Not proven: my inference is that a garbage-collection run (the divergence always fell near the same allocation count, about 10k log lines) fires a destructor of an object created by an earlier seeder that draws from the generator. I did not identify the exact object. The fix does not depend on identifying it. The plan's hypotheses (a) date-dependent branches and (c) state surviving the purge were ruled out: draws are evaluated before `txn()` skips a future row, and the first and empty-database seeds matched.

## Fix

`FinanceSeeder::amount(string $key, int $lo, int $hi)` derives each amount from `hash('sha256', 'finance-seed-1201|'.$key)`; keys are row kind plus month index (plus slot/day). `mt_srand(1201)` and every `mt_rand()` call were removed. Amount ranges, accounts, recurring items, bills, the overdue fitness fee and spikes are unchanged; only the concrete numbers changed once.

## Commits
- 0c6616a2 fix(17-21): derive finance seed amounts from keyed hashes, not the global mt_rand stream (seeder + new `tests/Feature/StagingFinanceSeedDeterminismTest.php`; test and fix committed together so the commit is green)

## Verification
- Red run before the fix: StagingFinanceSeedDeterminismTest 3 failed / 3 passed, then 5 failed / 1 passed.
- After: StagingFinanceSeedDeterminismTest + StagingDemoSeedTest + StagingSeedTest 49 passed; then two more runs of the first two files, 22 passed each (three green runs). Pint whole repo: PASS (1641 files).
- StagingDemoSeedTest untouched ("is deterministic" as strict as before). `tests/Feature/Finance/*Staging*` audit test was not separately run.

## Deviations
None from the plan other than committing Task 1's test together with Task 2 (green commit). No `resources/manual/` file touched; no user-visible change (staging seed internals).

## Not verified
- The exact GC/destructor culprit (see above).
- The new test has 5 datasets plus a 3-seed case: it takes about 1 minute per run.

## Self-Check: PASSED
