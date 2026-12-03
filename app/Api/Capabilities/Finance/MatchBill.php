<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\RecurringResource;
use App\Finance\Queries\RecurringQuery;
use App\Finance\Recurring\RecurringMatchService;
use App\Http\Requests\Finance\BillMatchRequest;
use App\Models\User;

class MatchBill implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly RecurringMatchService $matching,
        private readonly RecurringQuery $recurring,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $request = FinanceForm::resolve(
            BillMatchRequest::class, $user, 'POST', 'finance/recurring/{recurring}/bills/{date}/match',
            ['recurring' => (string) $input['recurring'], 'date' => (string) $input['due_date']], $input,
        );
        $this->matching->matchManually($viewer, $request->item(), $request->dueDate(), $request->transactionId());

        return RecurringResource::occurrence($this->recurring->bill($viewer, (string) $input['recurring'], $request->dueDate()) ?? abort(404));
    }
}
