<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\OverviewResource;
use App\Finance\Queries\BudgetQuery;
use App\Finance\Queries\OverviewQuery;
use App\Finance\Queries\RecurringQuery;
use App\Models\User;

/** The same month overview as the web Finance start page, over the accounts the holder is a member of. */
class GetOverview implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly OverviewQuery $overview,
        private readonly BudgetQuery $budgets,
        private readonly RecurringQuery $recurring,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $month = $this->view->month($input);
        $accountId = $this->view->accountId($viewer, $input);

        $summary = $this->overview->summary($viewer, $month, $accountId);
        $categories = $this->overview->categorySpending($viewer, $month, $accountId);
        $series = $this->overview->balanceSeries($viewer, $month, $accountId, 12);
        $budgetRows = $this->budgets->forMonth($viewer, $month, $accountId);
        $hasRecurring = $this->recurring->visible($viewer) !== [];
        $stillToPay = [];
        if ($hasRecurring) {
            foreach ($this->recurring->stillToPay($viewer, $month, $accountId) as $block) {
                $stillToPay[$block['currency']] = $block;
            }
        }

        $blocks = [];
        foreach ($summary as $currency => $sums) {
            $blocks[] = [
                'currency' => (string) $currency,
                'summary' => $sums,
                'stillToPay' => $hasRecurring ? ($stillToPay[$currency] ?? null) : null,
                'budgets' => $budgetRows[$currency] ?? [],
                'categorySpending' => $categories[$currency],
                'balanceSeries' => $series[$currency],
            ];
        }

        return OverviewResource::make($month, $accountId, $hasRecurring, $blocks);
    }
}
