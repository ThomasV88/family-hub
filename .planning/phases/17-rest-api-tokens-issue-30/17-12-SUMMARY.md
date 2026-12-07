---
phase: 17-rest-api-tokens-issue-30
plan: 12
subsystem: api
tags: [api, shopping, matrix]
requires: [17-09]
provides:
  - 12 shopping capabilities (lists, list state, items)
  - ListResource, ItemResource allowlists (no share-link data)
key-files:
  created:
    - app/Api/Capabilities/Shopping/ShoppingCapabilities.php
    - app/Api/Capabilities/Shopping/{ListView,ListLists,GetList,CreateList,UpdateList,DeleteList,LockList,FinishList,CopyList,AddItems,UpdateItem,SetItemState,DeleteItem}.php
    - app/Api/Resources/Shopping/ListResource.php
    - app/Api/Resources/Shopping/ItemResource.php
    - tests/Support/EndpointMatrix/api-shopping.php
    - tests/Feature/Api/Modules/ShoppingApiTest.php
  modified:
    - app/Api/Parity/shopping.php
commits: [b0c7df0c, 5e62c6bc]
completed: 2026-12-03
---

# Phase 17 Plan 12: Shopping capabilities Summary

All shopping list and item web routes are reachable through 12 capabilities over ListService, ItemService, ListStateService, ListPayload and ListQuery with the acting user. Shopping `pending` is now empty.

## Decisions / deviations
- One handler class per capability instead of ListWrites/ItemWrites: a handler does not receive the capability name, so grouping was not possible. Extra files: CreateList, UpdateList, DeleteList, LockList, FinishList, CopyList, AddItems, UpdateItem, SetItemState, DeleteItem, plus the helper ListView (list lookup via ListQuery::visibleTo + ShoppingAccess::canView, 404 for hidden and unknown alike).
- HTTP methods follow the plan table (PATCH update, POST lock, POST state), not the web verbs (PUT). `shopping_lock_list` takes `locked` (boolean, required) like the web lock route (the plan table implied lock only; the same capability also unlocks).
- Quantity rule: the web rule uses a closure, which cannot live in the registry (route:cache). The API uses regex `^\d{1,3}([.,]\d{1,2})?$` (decimal comma accepted, normalised by Quantity::normalise in the handler); the 0.01 to 999.99 range is still enforced by ItemService.
- Reminder (`remind_at`, local time `Y-m-dTH:i`): the "must be in the future" check lives in the UpdateList handler (the web does it in the FormRequest); invalid -> 422.
- Validation messages are rule keys only (the API returns `validation_failed` with field.rule keys), not the web's translation keys.
- Statuses: create_list, copy_list 201; add_items 200 (answers `{added, merged}`); deletes 204.
- Outputs: ListResource drops shareLinks, shopper, units, stores, candidates, catalog and the `share`/`mail`/`manageCatalog` abilities; no resource code contains "share" or "token" (grep acceptance = 0).
- Behaviour mirrored from web: a list the user has no place on answers 404 for reads and writes (child/grandparent/guest preset on the parent's list); the view-only preset gets 403 on every write at the level gate.
- Parity: all 12 `pending` routes moved to covers; no new exclusions (existing exclusions for catalog/store images and list mail unchanged; share-link routes and the public shared list were already excluded elsewhere).

## Verification
- tests/Feature/Api/ApiParityTest + tests/Unit/Api + tests/Unit/Arch: 88 passed.
- tests/Feature/Api + EndpointMatrixTest + tests/Feature/Shopping: 820 passed, 1 failed. The one failure is `EndpointMatrixTest` "has a matrix row for every named route": it lists the `api.recipes_*` routes of the parallel plan 17-13 that have no matrix rows yet. Not caused by this plan; no shopping row is missing.
- Pint (whole repo, docker): one style issue, in tests/Feature/Api/Modules/RecipesApiTest.php (plan 17-13, not touched). My files are clean. Host pint could not run (missing xml extension).
- Docker project fh1712, `down -v` after each run.
- Not verified: a full-suite run (by instruction); the final state of the Recipes/To-do suites that are changing in parallel.
- Test note: the Laravel test app keeps the first resolved bearer token, so ShoppingApiTest calls `forgetGuards()` before using a second token for the same user (same as the endpoint matrix).

## Known Stubs
None. User documentation: no web UI change; API documented in 17-19.

## Threat flags
None new. T-17-42 (share-link data absent, tested by creating a share link through the web route and grepping all responses), T-17-77 (404 for hidden lists), T-17-78 (delete needs the delete grant, tested and in the matrix) mitigated.

## Self-Check: PASSED
