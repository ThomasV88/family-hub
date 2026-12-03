<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Http\Requests\Health\StorePersonRequest;
use App\Medical\Queries\SubjectQuery;
use App\Models\User;

class CreatePerson implements CapabilityHandler
{
    public function __construct(private readonly HealthView $view, private readonly SubjectQuery $subjects) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $request = HealthForm::resolve(StorePersonRequest::class, $user, 'POST', 'health/people', [], $input);
        $viewer = $this->view->viewer($user);
        $subject = $this->subjects->create($viewer, $request->validated());

        return ['person' => $this->view->person($viewer, $subject)];
    }
}
