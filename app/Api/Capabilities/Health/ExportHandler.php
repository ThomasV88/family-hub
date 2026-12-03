<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\ApiDenied;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Medical\Export\Exporter;
use App\Medical\Queries\DocumentQuery;
use App\Medical\Specialty;
use App\Medical\Viewer;
use App\Models\MedicalSubject;
use App\Models\User;

/**
 * Shared part of the two export builders: the person (Edit scope, like the web), the options with the web's own rules
 * and the audit row, which is written first so an export that cannot be audited is never produced (not caught).
 */
abstract class ExportHandler extends DocumentHandler
{
    public function __construct(HealthView $view, DocumentQuery $documents, protected readonly Exporter $exporter, protected readonly AuditLogger $audit)
    {
        parent::__construct($view, $documents);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: Viewer, 1: MedicalSubject, 2: array{scope: string, specialty: ?string, include_unverified: bool, format: string}}
     */
    protected function prepare(User $user, array $input, string $format): array
    {
        [$viewer, $subject] = $this->person($user, $input, AccessLevel::Edit);
        $scope = (string) ($input['scope'] ?? 'all');
        $specialty = $input['specialty'] ?? null;
        if ($scope === 'specialty' && (! is_string($specialty) || Specialty::tryFrom($specialty) === null)) {
            throw new ApiDenied('validation_failed', [], ['specialty.required']);
        }
        $options = [
            'scope' => $scope,
            'specialty' => $scope === 'specialty' ? (string) $specialty : null,
            'include_unverified' => (bool) ($input['include_unverified'] ?? false),
            'format' => (string) ($input['format'] ?? 'json'),
        ];
        $this->audit->record(AuditEvent::MedicalExported, $user, [
            'subject' => (string) $subject->getKey(),
            'scope' => $scope === 'specialty' ? 'specialty' : 'person',
            'format' => $format === 'html' ? 'json' : $format,
        ], null, Module::Health);

        return [$viewer, $subject, $options];
    }
}
