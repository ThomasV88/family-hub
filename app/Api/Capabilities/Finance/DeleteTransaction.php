<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Finance\Queries\TransactionQuery;
use App\Finance\Transactions\TransactionWriter;
use App\Models\User;

class DeleteTransaction implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly TransactionQuery $transactions,
        private readonly TransactionWriter $writer,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $leg = $this->transactions->findVisible($viewer, (string) $input['transaction']);
        abort_if($leg === null, 404);

        $this->writer->delete($viewer, $leg, $this->transactions->visibleCounterpart($viewer, $leg));

        return [];
    }
}
