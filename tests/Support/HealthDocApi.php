<?php

namespace Tests\Support;

use App\Medical\Queries\AiRunQuery;
use App\Medical\Viewer;
use App\Models\MedicalAiExtraction;
use App\Models\MedicalDocument;
use App\Models\MedicalSubject;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

/**
 * Fixtures of the Health documents API tests and matrix rows (17-17): documents with files on the fake medical disk, a
 * ready AI proposal and the notice acknowledgment. Nothing here starts an AI CLI: runs are only queued rows, and the job
 * bus is faked wherever a run can be started.
 */
final class HealthDocApi
{
    /** A renderable two-page PDF document with its file on the fake medical disk. */
    public static function pdf(MedicalSubject $subject, array $attrs = []): MedicalDocument
    {
        $doc = MedicalDocument::factory()->pdf()->create(array_merge(['subject_id' => $subject->getKey(), 'title' => 'Blood test'], $attrs));
        Storage::disk('medical')->put($doc->path, MedicalFileFixtures::pdfPages(2));

        return $doc;
    }

    /** An image document with a full and a thumbnail file on the fake medical disk. */
    public static function image(MedicalSubject $subject, array $attrs = []): MedicalDocument
    {
        $doc = MedicalDocument::factory()->image()->create(array_merge(['subject_id' => $subject->getKey(), 'title' => 'X-ray'], $attrs));
        Storage::disk('medical')->put($doc->path, ImageFixtures::jpeg());
        Storage::disk('medical')->put($doc->thumb_path, ImageFixtures::jpeg(16, 12));

        return $doc;
    }

    /** @return array<string, mixed> */
    public static function proposal(string $marker = 'api'): array
    {
        return [
            'schema_version' => 1,
            'document_date' => null,
            'specialty_key' => null,
            'visits' => [['visited_on' => '2026-01-05', 'doctor' => $marker.' doctor', 'specialty_key' => 'general_practice', 'specialty_other' => null, 'diagnosis' => null, 'notes' => null]],
            'medications' => [['name' => $marker.' medication', 'dose' => '5 mg', 'schedule' => null, 'started_on' => null, 'ended_on' => null, 'notes' => null]],
            'allergies' => [],
            'vaccinations' => [],
        ];
    }

    public static function ready(MedicalDocument $doc, string $marker = 'api'): MedicalAiExtraction
    {
        return MedicalAiExtraction::factory()->forDocument($doc)->ready(self::proposal($marker), 2)->create();
    }

    /** The member has acknowledged the "document leaves the server" notice in the app; the job bus is faked. */
    public static function acknowledge(User $user): void
    {
        $viewer = Viewer::for($user);
        $query = app(AiRunQuery::class);
        $query->recordAcknowledgment($viewer, $query->providers());
        Bus::fake();
    }
}
