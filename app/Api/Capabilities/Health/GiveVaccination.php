<?php

namespace App\Api\Capabilities\Health;

use App\Access\AccessLevel;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Http\Requests\Health\MarkVaccinationGivenRequest;
use App\Medical\Queries\VaccinationQuery;
use App\Models\User;

class GiveVaccination implements CapabilityHandler
{
    public function __construct(private readonly HealthView $view, private readonly VaccinationQuery $vaccinations) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $person = (string) $input['person'];
        $id = (string) $input['vaccination'];
        $request = HealthForm::resolve(MarkVaccinationGivenRequest::class, $user, 'POST', 'health/people/{person}/vaccinations/{vaccination}/given', ['person' => $person, 'vaccination' => $id], $input);
        $viewer = $this->view->viewer($user);
        $subject = $this->view->subject($viewer, $person, AccessLevel::Edit);
        $data = $request->validated();
        abort_unless($this->vaccinations->markGiven($viewer, $subject, $id, $data['given_on'], $data['next_due_on'] ?? null), 404);

        // A new dose row is written and the old row's due date cleared, so the answer is the updated list of the person's vaccinations.
        return ['data' => $this->view->records($viewer, $subject, 'vaccination')];
    }
}
