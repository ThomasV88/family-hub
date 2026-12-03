<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\RecurringResource;
use App\Finance\Queries\RecurringQuery;
use App\Finance\Recurring\RecurringMatchService;
use App\Models\User;

class UnmatchBill implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly RecurringMatchService $matching,
        private readonly RecurringQuery $recurring,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $id = (string) $input['recurring'];
        $date = (string) $input['due_date'];
        abort_if($this->recurring->bill($viewer, $id, $date) === null, 404);
        $item = $this->recurring->findVisible($viewer, $id) ?? abort(404);

        $this->matching->unmatch($viewer, $item, $date);

        return RecurringResource::occurrence($this->recurring->bill($viewer, $id, $date) ?? abort(404));
    }
}
