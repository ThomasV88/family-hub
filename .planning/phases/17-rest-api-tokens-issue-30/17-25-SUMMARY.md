---
phase: 17-rest-api-tokens-issue-30
plan: 25
subsystem: wishlist
tags: [refactor, api-prep]
requirements: [CAP-02]
key-files:
  created: [app/Wishlist/Catalog/WishImageAccess.php, app/Wishlist/Catalog/LinkPreviewService.php]
  modified: [app/Http/Controllers/Wishlist/Owner/WishImageController.php, app/Http/Controllers/Wishlist/Owner/LinkPreviewController.php]
---

# Phase 17 Plan 25: WishImageAccess and LinkPreviewService extraction Summary

Pure refactor: picture visibility (`WishImageAccess::canSee`) and link-preview start/status/thumbnail (`LinkPreviewService`) now live in services, web controllers are thin adapters.

Commits: f5925f51 (WishImageAccess), f792c569 (LinkPreviewService). Both carry `Refs #30`.

## Verification
- `tests/Feature/Wishlist` + `tests/Unit/Arch`: 338 passed, 1 failed. The failure is `ApiArchTest` "capability handlers free of raw queries": `app/Api/Capabilities/Shopping/Catalog/ListCatalog.php uses ::query(`. That file belongs to a parallel plan (not touched by 17-25); out of scope.
- `tests/Unit/Wishlist` + `CacheHeadersTest`: 173 passed.
- Pint (whole repo): pass. No tests edited. Docker down -v done.

## Deviations
None. WishImageAccess takes WishlistMembers/GroupQuery/GroupAccess via constructor (container-resolved) instead of `app()` calls; logic otherwise verbatim.

## User documentation
No user-visible change (refactor).

## Not verified
Full suite not run; only the suites above.
