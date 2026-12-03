<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Http\Requests\Health\UpdatePersonRequest;
use App\Medical\Queries\SubjectQuery;
use App\Models\User;

/** Same form request as the web (name required; blood type, notes and contacts stay when not sent). */
class UpdatePerson implements CapabilityHandler
{
    public function __construct(private readonly HealthView $view, private readonly SubjectQuery $subjects) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $person = (string) $input['person'];
        $request = HealthForm::resolve(UpdatePersonRequest::class, $user, 'PATCH', 'health/people/{person}', ['person' => $person], $input);
        $viewer = $this->view->viewer($user);
        $subject = $request->subject();
        abort_unless($this->subjects->update($viewer, $subject, $request->validated()), 404);

        return ['person' => $this->view->person($viewer, $this->view->subject($viewer, (string) $subject->getKey()))];
    }
}
