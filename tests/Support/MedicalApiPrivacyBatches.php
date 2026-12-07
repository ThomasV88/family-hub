<?php

namespace Tests\Support;

/**
 * The `{batch}` route parameter of the upload-batch capabilities (17-27) for MedicalApiPrivacy, which is not edited. The
 * MedicalPrivacy scenario already seeds one open batch per person (tests/Support/MedicalPrivacy/zz_upload_batches.php: a visible
 * batch of the visible person, a canary-titled batch of a hidden person), so the providers only name them. Idempotent; call it
 * once per test file. Plan 17-34 adds `{item}` (the batch's pending item).
 */
final class MedicalApiPrivacyBatches
{
    public static function register(): void
    {
        MedicalApiPrivacy::extend('batch', fn (array $c) => (string) $c['batch'], fn (array $c) => (string) $c['hidden']['batch']);
        MedicalApiPrivacy::extend('item', fn (array $c) => (string) $c['batch_item'], fn (array $c) => (string) $c['hidden']['batch_item']);
    }
}
