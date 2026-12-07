<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Finance\Transactions\TransactionWriter;
use App\Http\Requests\Finance\TransactionRequest;
use App\Models\User;

/**
 * Same checks and writer as the web form. A transfer writes two legs and answers with the transfer's own fields (the
 * legs have no single id); everything else answers with the new transaction.
 */
class CreateTransaction implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly TransactionWriter $writer) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $request = FinanceForm::resolve(TransactionRequest::class, $user, 'POST', 'finance/transactions', [], $input);
        $viewer = $this->view->viewer($user);
        $date = (string) $request->input('booked_on');
        $description = $request->input('description');
        $note = $request->input('note');

        if ($request->input('kind') === 'transfer') {
            $from = $request->fromAccount();
            $to = $request->toAccount();
            $this->writer->createTransfer($viewer, $from, $to, $request->magnitude(), $date, $description, $note);

            return [
                'kind' => 'transfer',
                'from_account_id' => (string) $from->id,
                'to_account_id' => (string) $to->id,
                'amount_minor' => (string) $request->magnitude(),
                'currency' => (string) $from->currency,
                'booked_on' => $date,
            ];
        }

        $row = $this->writer->createSingle($viewer, $request->account(), (string) $request->input('kind'), $request->magnitude(), $date, (string) $description, $request->category()?->id, $note);

        return $this->view->transaction($viewer, (string) $row->id) ?? abort(404);
    }
}
