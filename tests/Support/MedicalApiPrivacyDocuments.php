<?php

namespace Tests\Support;

use Illuminate\Support\Str;

/**
 * The route parameters and query variants of the Health documents capabilities (17-17) for MedicalApiPrivacy, which is
 * not edited: `document` and `extraction` come from the document and AI areas of the MedicalPrivacy scenario, `page` is
 * hidden as a uuid (an int parameter given a uuid is the same 404 as a random one). Idempotent; call it once per test file.
 */
final class MedicalApiPrivacyDocuments
{
    public static function register(): void
    {
        MedicalApiPrivacy::extend('document', fn (array $c) => (string) $c['document'], fn (array $c) => (string) $c['hidden']['document']);
        MedicalApiPrivacy::extend('extraction', fn (array $c) => (string) $c['extraction'], fn (array $c) => (string) $c['hidden']['extraction']);
        MedicalApiPrivacy::extend('page', fn (array $c) => '1', fn (array $c) => (string) Str::uuid7());
        // A search that matches the hidden canary text, and one that matches the visible text.
        MedicalApiPrivacy::variants('health_search', fn (array $c) => [
            ['q' => MedicalPrivacy::CANARY],
            ['q' => 'Visible'],
            ['q' => 'paracetamol', 'person' => (string) $c['person']->getKey()],
        ]);
        MedicalApiPrivacy::variants('health_get_export_print', fn (array $c) => [['scope' => 'all', 'include_unverified' => '1']]);
        MedicalApiPrivacy::variants('health_download_export', fn (array $c) => [['format' => 'md', 'include_unverified' => '1'], ['scope' => 'specialty', 'specialty' => 'general_practice']]);
        MedicalApiPrivacy::variants('health_get_document_preview', fn (array $c) => [['variant' => 'view']]);
    }
}
