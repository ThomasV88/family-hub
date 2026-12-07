<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Finance\Queries\RecurringQuery;
use App\Finance\Recurring\RecurringWriter;
use App\Models\User;

class DeleteRecurring implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly RecurringQuery $recurring,
        private readonly RecurringWriter $writer,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $id = (string) $input['recurring'];
        abort_if($this->recurring->findVisible($viewer, $id) === null, 404);

        $this->writer->delete($viewer, $id);

        return [];
    }
}
