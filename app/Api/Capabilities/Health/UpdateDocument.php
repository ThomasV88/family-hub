<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\Resources\Health\DocumentResource;
use App\Http\Requests\Health\UpdateDocumentRequest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Renames a document and attaches it to a visit (visit_id) or detaches it (visit_id null), with the web's own rules. */
class UpdateDocument extends DocumentHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [$viewer, $subject] = $this->document($user, $input, AccessLevel::Edit);
        $id = (string) $input['document'];
        $request = HealthForm::resolve(UpdateDocumentRequest::class, $user, 'PATCH', 'health/people/{person}/documents/{document}', ['person' => (string) $input['person'], 'document' => $id], $input);

        $visit = $request->input('visit_id');
        try {
            $saved = $this->documents->update($viewer, $subject, $id, (string) $request->validated('title'), $request->has('visit_id'), is_string($visit) && $visit !== '' ? $visit : null);
        } catch (ValidationException $e) {
            throw new ApiDenied('validation_failed', [], HealthForm::errorKeys($e->errors()));
        }
        abort_unless($saved, 404);

        return DocumentResource::make($this->documents->find($viewer, $subject, $id) ?? abort(404));
    }
}
