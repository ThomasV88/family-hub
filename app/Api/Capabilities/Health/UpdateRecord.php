<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Models\User;

/** Same form request and query as the web update; a hidden person or record is a 404. */
abstract class UpdateRecord extends RecordHandler
{
    public function __construct(private readonly HealthView $view) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $kind = $this->recordKind();
        $person = (string) $input['person'];
        $id = (string) $input[$kind->kind];
        $request = HealthForm::resolve($kind->request, $user, 'PATCH', $kind->pattern(true), ['person' => $person, $kind->kind => $id], $input);
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, $person, AccessLevel::Edit);

        abort_unless(app($kind->query)->update($viewer, $subject, $id, $request->validated()), 404);

        return $this->view->record($viewer, $subject, $kind->kind, $id) ?? abort(404);
    }
}
