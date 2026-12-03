<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Finance\Recurring\RecurringMatchService;
use App\Http\Requests\Finance\BillRecordRequest;
use App\Models\User;

/** Records the payment of an open occurrence (`due_date` replaces the web's date path segment). */
class RecordBill implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly RecurringMatchService $matching) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $request = FinanceForm::resolve(
            BillRecordRequest::class, $user, 'POST', 'finance/recurring/{recurring}/bills/{date}/record',
            ['recurring' => (string) $input['recurring'], 'date' => (string) $input['due_date']], $input,
        );
        $tx = $this->matching->recordPayment($viewer, $request->item(), $request->dueDate(), $request->payment());

        return $this->view->transaction($viewer, (string) $tx->id) ?? abort(404);
    }
}
