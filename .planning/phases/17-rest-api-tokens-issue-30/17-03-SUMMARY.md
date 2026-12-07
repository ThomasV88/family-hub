# Phase 17 Plan 03: Wishlist extraction Summary

Pure refactor: Wishlist inline lookups moved into user-taking query classes split by the privacy boundary, list pages got Request-free props.

## Delivered
- `App\Wishlist\Catalog\WishQuery` (find, ownerSideVisible), `Groups\GroupQuery` (find, visibleTo), `Giving\GiverWishQuery` (giverVisible), `Occasions\MemberDatesService` (update).
- `ListPage` / `GiverListPage`: `propsFor` and `groupPropsFor` (option `wish`); `props`/`groupProps`/`render*` delegate. Inertia output unchanged.
- Ten controllers rewired; no `Wish|WishlistGroup|WishOccasion|User::query()` remains in `app/Http/Controllers/Wishlist`. Web statuses unchanged (findOrFail became `find() ?? abort(404)`; group `find` null still 403).
- Tests: `tests/Feature/Wishlist/WishQueryTest.php` (4 tests, own/managed/gifts/shared/unknown id, props parity).

## Commits
- refactor(17-03): wishlist query classes and request-free list props
- refactor(17-03): wishlist controllers use query classes

## Deviations
- [Rule 3] Two files not in the plan list were touched: `app/Wishlist/Giving/GivingGuard.php` (new non-throwing `canGive(User, Wish): bool`; `authorize()` now uses it, all failures still 403, so `giverVisible` reuses the existing rule instead of duplicating it) and `app/Wishlist/WishlistMembers.php` (new `findMember(int): ?User`, as the plan anticipated).
- `ownerSideVisible` also requires Wishlist view grant (WishAccess::canView). Shared-mode group members are not recipient-side, so they get null there (per spec: gifts-mode recipient side only).
- ListController user lookup is `findMember() ?? abort(404)` (same as findOrFail).
- Pint was run over `app/Wishlist` and `app/Http/Controllers/Wishlist` only; no other plan's files touched.

## Verification
- `pest tests/Feature/Wishlist tests/Unit/Arch tests/Feature/Access/EndpointMatrixTest.php`: 608 passed (4396 assertions). WishlistPrivacyArchTest and existing tests unmodified.
- `pint --test`: PASS. Compose project `fh1703` torn down with `down -v`.
- Not run: the full suite beyond those directories.

## User documentation
No user-visible change (internal refactor); manual and help untouched.

## Self-Check: PASSED
