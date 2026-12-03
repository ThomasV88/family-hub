<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\BudgetResource;
use App\Finance\Budgets\BudgetWriter;
use App\Finance\Queries\BudgetQuery;
use App\Http\Requests\Finance\BudgetRequest;
use App\Models\User;

/** Sets the limit that applies from `from_month` on (a new version of the budget, as the web). */
class UpdateBudget implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly BudgetWriter $writer,
        private readonly BudgetQuery $budgets,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $request = FinanceForm::resolve(BudgetRequest::class, $user, 'PATCH', 'finance/budgets/{budget}', ['budget' => (string) $input['budget']], $input);
        $row = $request->budget();
        $this->writer->save($viewer, (string) $row->category_id, (string) $row->currency, $request->fromMonth(), $request->minor());

        return BudgetResource::make($this->budgets->versionAt((string) $row->category_id, (string) $row->currency, $request->fromMonth()) ?? abort(404));
    }
}
