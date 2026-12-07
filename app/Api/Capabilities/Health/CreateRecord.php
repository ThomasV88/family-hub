<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Models\User;

/** Same form request (rules, person lookup) and query as the web create; answers the new record as the web list shows it. */
abstract class CreateRecord extends RecordHandler
{
    public function __construct(private readonly HealthView $view) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $kind = $this->recordKind();
        $person = (string) $input['person'];
        $request = HealthForm::resolve($kind->request, $user, 'POST', $kind->pattern(false), ['person' => $person], $input);
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, $person, AccessLevel::Edit);

        $model = app($kind->query)->create($viewer, $subject, $request->validated());
        $id = $kind->kind === 'vaccination' ? (string) $model->public_id : (string) $model->getKey();

        return $this->view->record($viewer, $subject, $kind->kind, $id) ?? abort(404);
    }
}
