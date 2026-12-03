<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\CapabilityHandler;
use App\Medical\Queries\DocumentQuery;
use App\Medical\Viewer;
use App\Models\MedicalDocument;
use App\Models\MedicalSubject;
use App\Models\User;

/**
 * Shared lookups of the document handlers. A person the holder may not see (or may not change, for a write) and a
 * document that is hidden, archived, unknown or another person's are one and the same 404, never a 403 or a validation
 * error that could tell them apart: the lookups always run before any input is validated.
 */
abstract class DocumentHandler implements CapabilityHandler
{
    public function __construct(protected readonly HealthView $view, protected readonly DocumentQuery $documents) {}

    /** @return array{0: Viewer, 1: MedicalSubject} */
    protected function person(User $user, array $input, AccessLevel $min = AccessLevel::View): array
    {
        $viewer = $this->view->viewer($user);

        return [$viewer, $this->view->subject($viewer, (string) $input['person'], $min)];
    }

    /** @return array{0: Viewer, 1: MedicalSubject, 2: MedicalDocument} */
    protected function document(User $user, array $input, AccessLevel $min = AccessLevel::View): array
    {
        [$viewer, $subject] = $this->person($user, $input, $min);
        $document = $this->documents->find($viewer, $subject, (string) $input['document'], $min) ?? abort(404);

        return [$viewer, $subject, $document];
    }
}
