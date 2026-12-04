---
phase: 17-rest-api-tokens-issue-30
plan: 23
requirements: [API-04, API-02, CAP-02, CAP-04]
---

# Phase 17 Plan 23: Shopping pictures, logos and list e-mail over the API Summary

Seven capabilities added to `ShoppingCapabilities`: `shopping_get|upload|delete_catalog_image`, `shopping_get|upload|delete_store_image`, `shopping_mail_list`. `app/Api/Parity/shopping.php` now has `'excluded' => []`.

## Commits (Refs #30)
- 22877b65 picture/logo handlers, ShoppingForm, `CatalogService::find`, `StoreService::find`
- b74e22d8 mail handler, MailQuota, capability definitions, parity, matrix rows, ShoppingMediaApiTest

## Behaviour
- Reads: `GET /api/v1/shopping/catalog/{item}/image?variant=full|thumb` and `.../stores/{store}/image?variant=...` (variant required, 422 otherwise) stream the stored JPEG via ApiFile (no-store, attachment, nosniff). No picture or unknown id is 404. Level View (like the web).
- Uploads: multipart `image`, run through `UploadShoppingImageRequest` (via the in-memory `ShoppingForm`) and `ShoppingImageStore::storeCatalogImage|storeStoreLogo` (sniffing, re-encoding, EXIF stripped). Refusals are 422 with keys `image.image.err_type|err_size|err_pixels`; answers CatalogItemResource/StoreResource (`has_image`). Own counter 20 uploads/minute per member (`api-shopping-images:<id>`), separate from the web's throttle; 429 with Retry-After.
- Delete: destructive (delete grant), 204.
- Mail: `POST /api/v1/shopping/lists/{list}/mail` body `addresses[]`; lookup like MailController (hidden/unknown 404, no mail right 403), `MailListRequest` run unchanged (lower-case/dedup, per_send cap, rfc+strict, MailAddress::acceptable), then MailQuota, then `ShoppingListMailer::send`; answers `{sent: N}`. The mailer's per-address daily cap (web JSON 429) is mapped to the API 429 shape. Audit: the mailer's address-free `shopping_list_mailed` row plus the `api_call` row.

## Shared limiter key derivation (for the record)
`MailQuota` reads the limits from the named limiter `shopping-mail` itself (`RateLimiter::limiter('shopping-mail')` called with a request whose user is the member), so AppServiceProvider is unchanged and numbers are never copied. Stored key = `md5('shopping-mail' . $limit->key)` (what `ThrottleRequests::handleRequestUsingNamedLimiter` builds with hashed keys, the default), i.e. md5 of `shopping-mail` + `shopping-mail-h:<userId>` and `shopping-mail-d:<userId>`. Same semantics as the web: check all, then hit all (every attempt counts). Caveat: if the app ever calls `ThrottleRequests::shouldHashKeys(false)` the derivation must change; the shared-budget test would catch that.

## For 17-32 (nginx upload limits)
API upload URIs: `POST /api/v1/shopping/catalog/{id}/image`, `POST /api/v1/shopping/stores/{id}/image`. Max accepted file sizes: catalog 5 MiB (`shopping.catalog_image_max_bytes`), store logo per `shopping.store_logo_max_bytes` (web uses the default body limit for these routes too).

## Deviations
- Upload and delete answers: upload answers the updated resource 200 (not 201: it replaces a picture).
- Added `CatalogService::find` / `StoreService::find` (small read methods) because handlers may not call `::query(`; web controller untouched.
- Registered in `ShoppingCapabilities` (not a new list class); handler files are one class per capability plus a shared base, like earlier plans.
- Matrix rows do not use real files: items without a picture (reads 404 for every role passing the gate, upload without file 422, delete 204); real files and the mail budget are in ShoppingMediaApiTest. Mail rows: parent 200, other editors 404 (not on list), preset 403.
- Rule 1: first mail description exceeded the 300 char registry limit; shortened.

## Verification (Docker project fh1723, down -v after)
- ShoppingMediaApiTest 11 passed (142 assertions); tests/Unit/Api and ApiArchTest pass except RegistryIntegrityTest "accepts every registered capability", which currently fails only on another plan's finance import capabilities (finance_stage_import, finance_get_import, finance_undo_import) in flight.
- ApiParityTest, tests/Feature/Shopping (web mail and image suites), ShoppingMediaApiTest, ShoppingCatalogApiTest, ShoppingApiTest: 400 passed.
- EndpointMatrixTest + ApiMatrixTest filtered to the 7 capabilities: 7 passed (49 assertions).
- Pint whole repo: my files clean; failures only in another plan's files (FinanceCapabilities.php ordered_imports, FinanceImportApiTest.php unused import).
- Not run: full matrix and full suite, OpenApiTest (stays red until 17-33), not regenerated.
- An early first run showed the first download test returning 404 once; it passed in every later run (5 runs) with no code change in between that touches that path, cause not identified (possibly another plan's route changes mid-flight). Reported honestly.

## Threat flags
None new. T-17-90..93 covered by tests (disguised/oversized upload, shared budget, no addresses in audit or log, no paths/base64 in JSON).

## User documentation
No web UI change; API manual in 17-33. No resources/manual file touched.

## Known stubs
None.

## Self-Check: PASSED
