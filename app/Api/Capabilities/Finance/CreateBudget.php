<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\BudgetResource;
use App\Finance\Budgets\BudgetWriter;
use App\Finance\Queries\BudgetQuery;
use App\Http\Requests\Finance\BudgetRequest;
use App\Models\User;

class CreateBudget implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly BudgetWriter $writer,
        private readonly BudgetQuery $budgets,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $request = FinanceForm::resolve(BudgetRequest::class, $user, 'POST', 'finance/budgets', [], $input);
        $categoryId = (string) $request->category()->id;
        $this->writer->save($viewer, $categoryId, $request->currency(), $request->fromMonth(), $request->minor());

        return BudgetResource::make($this->budgets->versionAt($categoryId, $request->currency(), $request->fromMonth()) ?? abort(404));
    }
}
