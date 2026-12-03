<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Models\User;

/** The only unverified to verified transition. A record that needs no verification (manual or already verified) is answered as it is. */
abstract class VerifyRecord extends RecordHandler
{
    public function __construct(private readonly HealthView $view) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $kind = $this->recordKind();
        $id = (string) $input[$kind->kind];
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, (string) $input['person'], AccessLevel::Edit);
        $query = app($kind->query);
        abort_unless($query->verify($viewer, $subject, $id) || $query->find($viewer, $subject, $id, AccessLevel::Edit) !== null, 404);

        return $this->view->record($viewer, $subject, $kind->kind, $id) ?? abort(404);
    }
}
