<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\RecurringResource;
use App\Finance\Queries\RecurringQuery;
use App\Finance\Recurring\RecurringWriter;
use App\Http\Requests\Finance\RecurringRequest;
use App\Models\User;

/** Schedule mode, like the web form. The new item is the newest one of that name on the account. */
class CreateRecurring implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly RecurringWriter $writer,
        private readonly RecurringQuery $recurring,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $request = FinanceForm::resolve(RecurringRequest::class, $user, 'POST', 'finance/recurring', [], $input);
        $account = $request->account();
        $changes = $request->changes();
        $this->writer->create($viewer, $account, $changes);

        $created = collect($this->recurring->visible($viewer, (string) $account->id))
            ->filter(fn (object $r) => $r->name === $changes['name'])
            ->sortByDesc(fn (object $r) => [(string) $r->created_at, (string) $r->id])
            ->first();

        return RecurringResource::make($created ?? abort(404));
    }
}
