<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Medical\Queries\SubjectQuery;
use App\Models\User;

/** A hidden, unknown or not archived person is a 404. */
class RestorePerson implements CapabilityHandler
{
    public function __construct(private readonly HealthView $view, private readonly SubjectQuery $subjects) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $id = (string) $input['person'];
        abort_unless($this->subjects->restore($viewer, $id), 404);

        return ['person' => $this->view->person($viewer, $this->view->subject($viewer, $id))];
    }
}
