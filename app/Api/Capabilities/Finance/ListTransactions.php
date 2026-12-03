<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\TransactionResource;
use App\Finance\Queries\TransactionQuery;
use App\Finance\Transactions\TransactionPresenter;
use App\Models\User;

/** One month of transactions with the web filters and web paging (page_size per page), visible accounts only. */
class ListTransactions implements CapabilityHandler
{
    public function __construct(
        private readonly FinanceView $view,
        private readonly TransactionQuery $transactions,
        private readonly TransactionPresenter $presenter,
    ) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $accountId = $this->view->accountId($viewer, $input);
        $filters = [
            'q' => is_string($input['q'] ?? null) ? mb_substr(trim($input['q']), 0, 100) : '',
            'type' => $input['type'] ?? 'all',
            'category' => $input['category'] ?? 'all',
            'source' => $input['source'] ?? 'all',
        ];
        $month = $this->view->month($input);
        $result = $this->transactions->page($viewer, $accountId, $month, $filters, (int) ($input['page'] ?? 1));
        $names = $this->view->accountNames($viewer);

        return [
            'month' => $month,
            'data' => array_map(fn ($r) => TransactionResource::make($this->presenter->row($r, $names)), $result['rows']),
            'page' => ['current' => $result['page'], 'total' => $result['total'], 'has_more' => $result['hasMore']],
        ];
    }
}
