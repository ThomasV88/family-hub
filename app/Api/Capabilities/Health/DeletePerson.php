<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Medical\Queries\SubjectQuery;
use App\Models\User;

/** Deletes a person inside the delete window, archives them with everything below them after it; answers which happened. */
class DeletePerson implements CapabilityHandler
{
    public function __construct(private readonly HealthView $view, private readonly SubjectQuery $subjects) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, (string) $input['person'], AccessLevel::Edit);
        $outcome = $this->subjects->remove($viewer, $subject);
        abort_if($outcome === null, 404);

        return ['outcome' => $outcome];
    }
}
