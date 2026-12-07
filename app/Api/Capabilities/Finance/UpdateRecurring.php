<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\RecurringResource;
use App\Finance\Queries\RecurringQuery;
use App\Finance\Recurring\RecurringWriter;
use App\Http\Requests\Finance\RecurringRequest;
use App\Models\User;

class UpdateRecurring implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly RecurringWriter $writer,
        private readonly RecurringQuery $recurring,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $id = (string) $input['recurring'];
        $request = FinanceForm::resolve(RecurringRequest::class, $user, 'PATCH', 'finance/recurring/{recurring}', ['recurring' => $id], $input);
        $this->writer->update($viewer, $request->item(), $request->changes());

        return RecurringResource::make($this->recurring->findVisible($viewer, $id) ?? abort(404));
    }
}
