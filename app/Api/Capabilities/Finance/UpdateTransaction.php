<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Finance\Transactions\TransactionWriter;
use App\Http\Requests\Finance\TransactionRequest;
use App\Models\User;

/** A hidden or unknown transaction is a 404 (resolved by the web request through TransactionQuery::findVisible). */
class UpdateTransaction implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly TransactionWriter $writer) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $id = (string) $input['transaction'];
        $request = FinanceForm::resolve(TransactionRequest::class, $user, 'PATCH', 'finance/transactions/{transaction}', ['transaction' => $id], $input);
        $viewer = $this->view->viewer($user);
        $this->writer->update($viewer, $request->leg(), $request->counterpart(), $request->changes());

        return $this->view->transaction($viewer, $id) ?? abort(404);
    }
}
