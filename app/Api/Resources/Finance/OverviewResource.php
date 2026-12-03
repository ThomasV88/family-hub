<?php

namespace App\Api\Resources\Finance;

use App\Api\ApiResource;

/** The month overview per currency over the viewer's visible accounts only (OverviewQuery, BudgetQuery, RecurringQuery). */
final class OverviewResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'month' => 'string',
            'account_id' => 'string|null',
            'has_recurring' => 'boolean',
            'blocks' => 'array',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks  one per currency, built by GetOverview
     * @return array<string, mixed>
     */
    public static function make(string $month, ?string $accountId, bool $hasRecurring, array $blocks): array
    {
        return [
            'month' => $month,
            'account_id' => $accountId,
            'has_recurring' => $hasRecurring,
            'blocks' => array_map(fn (array $b) => [
                'currency' => $b['currency'],
                'income_minor' => $b['summary']['incomeMinor'],
                'spending_minor' => $b['summary']['spendingMinor'],
                'balance_minor' => $b['summary']['balanceMinor'],
                'still_to_pay' => $b['stillToPay'] === null ? null : RecurringResource::stillToPay($b['stillToPay']),
                'budgets' => array_map(fn (array $x) => BudgetResource::progress($x, $b['currency']), $b['budgets']),
                'category_spending' => [
                    'total_minor' => $b['categorySpending']['totalMinor'],
                    'items' => array_map(fn (array $i) => [
                        'category_id' => $i['categoryId'],
                        'amount_minor' => $i['amountMinor'],
                        'percent' => $i['percent'],
                    ], $b['categorySpending']['all']),
                ],
                'balance_series' => array_map(fn (array $p) => ['month' => $p['month'], 'balance_minor' => $p['balanceMinor']], $b['balanceSeries']),
            ], $blocks),
        ];
    }
}
