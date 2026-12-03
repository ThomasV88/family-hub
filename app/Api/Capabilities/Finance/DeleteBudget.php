<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Finance\Budgets\BudgetWriter;
use App\Http\Requests\Finance\BudgetRequest;
use App\Models\User;

class DeleteBudget implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly BudgetWriter $writer) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $request = FinanceForm::resolve(BudgetRequest::class, $user, 'DELETE', 'finance/budgets/{budget}', ['budget' => (string) $input['budget']], $input);
        $this->writer->remove($viewer, $request->budget(), $request->fromMonth());

        return [];
    }
}
