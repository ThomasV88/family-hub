# Phase 17 Plan 34: Upload batch item review capabilities Summary

Six item-review capabilities (current, choices, adjustments, rescan, continue, remove) on top of BatchHandler; health-documents.php now excludes nothing.

## Done
- SetBatchCurrent, SetBatchChoices, SetBatchAdjustments, RescanBatchItem, ContinueBatchItem, RemoveBatchItem call the same UploadBatchQuery methods and BatchKicker as the web controller. Rescan passes acknowledged=false (409 notice_required without the in-app acknowledgement); rescan and continue use the `ai` throttle; remove is destructive (delete grant). Health capability count 49 -> 55.
- `{item}` provider in MedicalApiPrivacyBatches; parity exclusions empty; matrix rows api-health-batch-items.php; HealthBatchItemsApiTest (5 tests).
- No web UI change: no user-visible change (API manual in 17-33).

## Deviations
- [Rule 3] tests/Support/MedicalPrivacy/zz_upload_batches.php (not in files_modified): the `current` payload also carries `item_id`, otherwise the API leak probe got 422 instead of 404.
- Removing an already finished item answers 409 `done` (the web answers 204 silently).
- No MedicalMutationScanTest change was needed (handlers call no table writes or store methods; test passes).

## Verification
Passed: HealthBatchItemsApiTest, HealthBatchesApiTest, HealthRecordsApiTest, HealthApiLeakTest, HealthApiLogScanTest, ApiParityTest, tests/Unit/Health, Unit/Arch, own matrix rows (6), Unit/Api except below. Pint: my files clean; whole-repo `pint --test` showed style issues only in other plans' files (Wishlist UploadWishImage, WishlistMediaApiTest, ApiTokenHolderTest).
Recorded, not fixed: RegistryIntegrityTest fails on `file_shape: wishlist_get_link_preview_image` (plan 17-35 in flight). Not run: full suite, OpenApiTest (red until 17-33).

Commits: see git log (`feat(17-34)`, `test(17-34)`).
