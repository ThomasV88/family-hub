---
phase: 17-rest-api-tokens-issue-30
plan: 35
subsystem: api-wishlist
tags: [api, wishlist, images, link-preview]
requirements: [API-04, API-02, CAP-02, CAP-03, CAP-04]
---

# Phase 17 Plan 35: Wish pictures and link previews as API capabilities

Seven capabilities in `App\Api\Capabilities\Wishlist\Images` (no reservation class used): wishlist_get_wish_image, wishlist_upload_wish_image, wishlist_delete_wish_image, wishlist_fetch_wish_image, wishlist_start_link_preview, wishlist_get_link_preview, wishlist_get_link_preview_image. `has_image` added to OwnWishResource and GiverWishResource. Parity excludes only `wishlist.share`.

Commit: single feat commit (tasks 1 and 2 touch the same capability file), carries `Refs #30`.

## Decisions for owner review
- Fetches (`wishlist_fetch_wish_image`, `wishlist_start_link_preview`) use throttle `ai` (10/hour + 30/day per token).
- API upload URI for 17-32's nginx body limit: `POST /api/v1/wishlist/wishes/{id}/image` (multipart field `image`).

## Deviations
- [Rule 3] `wishlist_get_link_preview_image` is `wishlist:read` / View / readOnly (plan said write scope/Edit): RegistryIntegrity requires every file capability to be readOnly GET with a read scope. The token only opens the holder's own preview, so it is not a weakening. `wishlist_get_link_preview` (JSON) stays write/Edit as planned.
- Visible-but-not-editable wish: 403 on upload/delete/fetch (as in the web); hidden or unknown wish: 404 (visibility checked first, so existence is not leaked).
- Upload validation runs the web `UploadWishImageRequest` rules/messages in memory; error keys are `image.wishlist.image.err_*`.
- Leak-suite providers: `WishlistPrivacy::ensureImage()/hiddenWish()` added; `apiUrls()` captures the visible wish picture (full, thumb) and a wish on a shared-mode group the viewer is outside of. Token-based preview reads are not captured (a token belongs to one member).

## Verification (Docker fh1735, down -v after)
- WishlistMediaApiTest, WishlistApiTest, WishlistApiLeakTest, ApiParityTest, tests/Unit/Arch, tests/Unit/Api, tests/Feature/Wishlist: 411 passed.
- EndpointMatrixTest `--filter=wishlist_`: 34 passed (the 7 new rows x 7 roles included).
- Pint whole repo: pass.
- Not run: full suite, OpenApiTest (stays red until 17-33).

## User documentation
No web UI change; API manual in 17-33. No `resources/manual/` files touched.

## Known stubs
None.

## Self-Check: PASSED
