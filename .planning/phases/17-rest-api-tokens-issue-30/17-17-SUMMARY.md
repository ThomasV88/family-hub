---
phase: 17-rest-api-tokens-issue-30
plan: 17
subsystem: api
tags: [api, health, documents, ai, exports, privacy, sensitive-throttle, medical-leak-suite]
requires: [17-16]
provides:
  - 20 Health documents / text / search / AI / export capabilities (HealthDocumentCapabilities), 19 on the `sensitive` throttle, the AI run start on `ai` (10/hour, 30/day per token)
  - files streamed through ApiFile (stored file or in-memory bytes), never base64 or URLs
  - every module pending list is now empty
key-files:
  created:
    - app/Api/Capabilities/Health/HealthDocumentCapabilities.php (+ DocumentHandler, ListDocuments, UploadDocument, UpdateDocument, DeleteDocument, DocumentFile, DocumentPreview, DocumentPage, GetDocumentText, DeleteDocumentText, SearchDocuments, StartAiRun, CancelAiRun, GetAiStatus, GetAiReview, DecideAiEntry + Accept/Reject/UndoAiEntry, GetExport, ExportHandler, GetExportPrint, DownloadExport)
    - app/Api/Resources/Health/{Document,DocumentText,SearchHit,AiRun,AiEntry}Resource.php
    - tests/Support/{HealthDocApi,MedicalApiPrivacyDocuments}.php, tests/Support/EndpointMatrix/api-health-documents.php
    - tests/Feature/Api/Modules/{HealthDocumentsApiTest,HealthAiApiTest}.php
  modified:
    - app/Api/ApiFile.php (optional in-memory bytes), app/Http/Controllers/Api/CapabilityController.php (streams bytes)
    - app/Api/Capabilities/Health/HealthForm.php (public errorKeys)
    - app/Api/Parity/health-documents.php (pending now empty)
    - tests/Feature/Api/Modules/{HealthApiLeakTest,HealthApiLogScanTest,HealthRecordsApiTest}.php, tests/Support/MedicalPrivacy/zz_ai.php
commits: [see git log, Refs #30]
completed: 2026-12-04
---

# Phase 17 Plan 17: Health documents, text, search, AI runs and exports Summary

Everything in Health is now reachable over the API for a token holding the scopes. Metadata needs `health:read`; the original file, preview, PDF page, recognised text, search, AI review and exports need `health:documents` as well; upload needs `health:write` + `health:documents`; deleting a document or its text needs the `delete` grant. A hidden person or document answers 404 identical to an unknown id on every one of the 20 capabilities.

## Behaviour
- Files: `ApiFile` streamed by CapabilityController with `Cache-Control: no-store, private`, `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`. Stored files go through the `medical` disk; rendered PDF pages and generated exports are returned from memory (new optional `ApiFile::$bytes`). JSON never carries paths, hashes, URLs or base64.
- Upload: web pipeline (StoreDocumentRequest rules, MedicalDocumentStore sniffing and re-encoding, per-person cap, visit check). Person looked up first (404), then validation (422 with message keys only), a disguised file is `file.upload.err_type`.
- Search: GET `health/search?q=&person=&page=` over DocumentSearchQuery with the viewer scope (see deviations: GET, q optional).
- AI: `health_start_ai_run` calls AiRunQuery::start with `acknowledged=false` always: the "document leaves the server" notice can only be acknowledged in the app, so a member who has not gets 409 `notice_required` (a token never acknowledges it, even when sending the flag, tested). Refusals are 409 with `consent_off|unavailable|unsupported|notice_required|active|busy`; success is 202 `{status, extraction_id}`. Status, review, accept (with optional `values`), reject, undo, cancel use the web queries; superseded is 409, no reviewable run is 409.
- Exports: `health_get_export` (filters), `health_get_export_print` (the print model as JSON), `health_download_export` (json/md file). Print and download write the MedicalExported audit row first, like the web.
- Audit by ids only (subject, document, record=extraction); tested that no title, file name, search text or recognised text reaches an audit row or a log file.

## Parity
Pending lists of all modules are empty. Covered: all 19 former pending routes. Still excluded with reasons: 10 `health.batches.*` upload-batch routes (health-documents.php), `health.people.ai_consent.update` (health-records.php). `health_list_documents` covers none (reason given).

## Deviations from Plan
1. **One handler class per capability, plus shared bases** (`DocumentHandler`, `DecideAiEntry`, `ExportHandler`) instead of the plan's grouped files (DocumentReads/Files/Writes/Text, HealthSearch, AiRuns, AiReview, Exports), same as 17-16. All new classes live in the existing `App\Api\Capabilities\Health` namespace so the arch allowlists are unchanged.
2. **Route parameters are int or uuid only**: preview `variant` is a query parameter (`thumb|view`), the AI entry key (`visit-0`) is a required body field `entry` on `POST .../ai/{extraction}/accept|reject|undo` (the web's DELETE-as-undo became `.../undo`), page is an int param.
3. **Search is GET** (the web uses POST to keep the query out of URLs). RegistryIntegrityTest requires read-only capabilities to be GET and POST ones to carry a write scope, so the query string `q` appears in the request URL (an nginx access log on the owner's server would record it; the app itself logs nothing). `q` is optional: no `q` or no usable term is an empty 200, so MedicalApiPrivacy can capture the base URL.
4. **Review, exports and the AI actions need Edit on the person like the web**, but the review and the three export capabilities are read-only (GET) and RegistryIntegrityTest forces read-only capabilities to `View`. Their handlers therefore enforce Edit through the person lookup: a view-only member gets 404 there (the write capabilities, whose level is Edit, give 403 from the gate).
5. **Print is JSON, not a file** (the web page is an Inertia view); only download and the three file reads are `responseType file`.
6. **ApiFile gained optional `bytes`** and CapabilityController streams it (needed for rendered pages and exports).
7. **HealthForm::errorKeys** made public for reuse (UploadDocument, DecideAiEntry).
8. **Support changes outside the plan files**: `tests/Support/MedicalPrivacy/zz_ai.php` payloads for accept/reject/undo now carry `entry` (the API needs it before the 404 lookup in the hidden-id probe; the web routes ignore it), HealthApiLeakTest registers the document providers (`MedicalApiPrivacyDocuments`, MedicalApiPrivacy itself untouched), captures with all health scopes, and accepts 404 on the preview and page URLs because the seeded visible PDF is a non-renderable stub and the preview needs an image (before/after equality and canary scans still cover them; content is proved in HealthDocumentsApiTest). HealthRecordsApiTest counts updated (45 health capabilities = 25 records + 20 documents).
9. Matrix rows are literal per capability (20 `api.health_*` rows) rather than helper-generated.

## Verification
- `tests/Feature/Api tests/Feature/Access tests/Unit/Arch tests/Unit/Api`: 751 passed, 1 failed (HealthRecordsApiTest scope-refusal loop replaced `{page}` with a uuid -> router 404); fixed, re-run of `tests/Feature/Api/Modules` + ApiParityTest passed (see completion note).
- `tests/Feature/Health` (web, with HealthApiLeakTest) 632 passed earlier after the zz_ai payload change.
- HealthDocumentsApiTest (12), HealthAiApiTest (5), HealthApiLogScanTest (3) pass; EndpointMatrixTest includes the 20 new rows x 7 roles; ApiMatrixTest and RegistryIntegrityTest include the 20 capabilities; ApiParityTest passes with every pending list empty.
- Pint over the whole repo passes (1619 files). Docker project fh1717, `down -v` after each run.
- Not verified: the full test suite (by instruction); nginx request body limit for large uploads on the API path (the web has a dedicated 12m location for its upload URL, `docker/nginx/snippets/laravel-locations.conf`; the API upload URL has none, so the default body limit applies until the deploy plan adds one); poppler rendering of a real-world PDF; any real AI CLI run (never started, job bus faked); Slovak/Polish (no UI text).

## User documentation
No web UI change; API documented in 17-19. No `resources/manual` files touched.

## Known Stubs
None.

## Threat flags
None new. T-17-62 (Viewer-scoped lookups, 404 parity probe over all 45 health capabilities, no-store/attachment/nosniff, no URLs or paths in JSON), T-17-63 (web upload pipeline, disguised and oversized upload tests), T-17-64 (`ai` limiter 10th ok / 11th 429, per token, plus the web spawn limits), T-17-65 (consent and in-app notice enforced, token cannot acknowledge), T-17-66 (destructive capabilities need `delete`, tested) mitigated.
