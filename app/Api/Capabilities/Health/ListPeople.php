<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Pagination;
use App\Medical\Queries\SubjectQuery;
use App\Models\MedicalSubject;
use App\Models\User;

/** The people the member sees in the web list (own record plus the people shared with them): id and name only, plus the archived people for members with Edit. */
class ListPeople implements CapabilityHandler
{
    public function __construct(private readonly HealthView $view, private readonly SubjectQuery $subjects) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $map = fn (MedicalSubject $p) => ['id' => (string) $p->getKey(), 'name' => $p->name];
        $page = Pagination::slice($this->subjects->visible($viewer)->map($map)->values()->all(), $input['cursor'] ?? null, $input['limit'] ?? null);

        return [
            'data' => $page['data'],
            'next_cursor' => $page['next_cursor'],
            'archived' => $this->subjects->archived($viewer)->map($map)->values()->all(),
        ];
    }
}
