# Phase 17 Plan 27: Health upload batch lifecycle over the API Summary

Four batch capabilities (create on the `ai` throttle, get, status, delete behind the delete grant) plus `upload_batch_id` on `health_upload_document`, all through UploadBatchQuery with 404 for hidden/unknown.

## Commits
- feat(17-27): capabilities, handlers, UploadBatchResource, upload change, parity
- test(17-27): HealthBatchesApiTest, MedicalApiPrivacyBatches, matrix rows, count 45->49

## Deviations
1. Create answers 201 also for an already open batch (`existing: true` in the body); a capability has one fixed success status and the runner is shared, so the plan's 200 was not done.
2. MedicalApiPrivacyBatches only names `{batch}`: the MedicalPrivacy scenario already seeds a visible and a hidden batch (zz_upload_batches.php), so no extra seeding.
3. MedicalMutationScanTest not edited: the new handlers do no direct mutation, the scan passes unchanged.
4. Batch upload response is built from the stored data (pending documents are not findable via DocumentQuery::find); batch refusals use `upload_batch_id.health.batch.err_closed|err_full|err_duplicate`.

## Verification
HealthBatchesApiTest (6), HealthDocumentsApiTest, HealthRecordsApiTest, HealthApiLeakTest, ApiParityTest, Unit/Health, Unit/Arch, own matrix rows (4) pass. Not green, from other in-flight plans: RegistryIntegrityTest (finance import descriptions/destructive shape), Pint (FinanceCapabilities, FinanceImportApiTest, ShoppingMediaApiTest). OpenApi sync not run (17-33).

User documentation: no web UI change; API manual in 17-33.

## Self-Check: PASSED
