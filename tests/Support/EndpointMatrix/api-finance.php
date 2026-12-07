<?php

use App\Models\FinanceAccount;
use App\Models\FinanceBudget;
use App\Models\FinanceCategory;
use App\Models\FinanceRecurring;
use App\Models\FinanceTransaction;

// REST API rows for the Finance module (real Bearer tokens per role, see EndpointMatrixTest). Statuses are literal on purpose.
// Finance is a sensitive module: every row carries the finance scopes explicitly. Only the parent preset holds Finance at Edit;
// child, grandparent, guest preset and the member without grants hold none (403), the admin has no module grant (403).

$fapiToday = fn (): string => now((string) config('family.timezone'))->toDateString();

$fapiExpense = function (array $users): array {
    $account = FinanceAccount::factory()->withMembers($users['parent'])->create();

    return ['transaction' => FinanceTransaction::factory()->onAccount($account)->expense(1000)
        ->create(['booked_on' => '2026-03-05', 'description' => 'Matrix'])->id];
};
$fapiCategory = fn (array $users): array => ['category' => FinanceCategory::factory()->create()->id];
$fapiBudget = function (array $users): array {
    FinanceAccount::factory()->withMembers($users['parent'])->create();

    return ['budget' => FinanceBudget::factory()->limit(40000)->create(['currency' => 'EUR', 'effective_from' => '2026-03-01'])->id];
};
$fapiRecurring = function (array $users): array {
    $account = FinanceAccount::factory()->withMembers($users['parent'])->create();

    return ['recurring' => FinanceRecurring::factory()->onAccount($account)->startingOn('2026-03-05')->create(['name' => 'Matrix bill'])->id];
};
$fapiOpenBill = function (array $users) use ($fapiToday): array {
    $account = FinanceAccount::factory()->withMembers($users['parent'])->create();

    return ['recurring' => FinanceRecurring::factory()->onAccount($account)->startingOn($fapiToday())->create(['name' => 'Matrix bill'])->id];
};

$fapi = fn (int $ok) => ['guest' => 401, 'admin' => 403, 'parent' => $ok, 'child' => 403, 'grandparent' => 403, 'guestPreset' => 403, 'noGrants' => 403];
$read = ['finance:read'];
$write = ['finance:write'];
$delete = ['finance:write', 'delete'];

return [
    'api.finance_get_overview' => ['method' => 'GET', 'uri' => '/api/v1/finance/overview', 'auth' => 'bearer', 'scopes' => $read, 'expect' => $fapi(200)],
    'api.finance_list_accounts' => ['method' => 'GET', 'uri' => '/api/v1/finance/accounts', 'auth' => 'bearer', 'scopes' => $read, 'expect' => $fapi(200)],
    'api.finance_list_transactions' => ['method' => 'GET', 'uri' => '/api/v1/finance/transactions', 'auth' => 'bearer', 'scopes' => $read, 'expect' => $fapi(200)],
    'api.finance_create_transaction' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/transactions', 'auth' => 'bearer', 'scopes' => $write,
        'data' => fn (array $users): array => [
            'kind' => 'expense', 'amount' => '12,34', 'booked_on' => '2026-03-05', 'description' => 'Matrix',
            'account_id' => FinanceAccount::factory()->withMembers($users['parent'])->create()->id,
        ],
        'expect' => $fapi(201),
    ],
    'api.finance_update_transaction' => [
        'method' => 'PATCH', 'uri' => '/api/v1/finance/transactions/{transaction}', 'auth' => 'bearer', 'scopes' => $write,
        'params' => $fapiExpense, 'data' => ['amount' => '1,00', 'description' => 'Changed'], 'expect' => $fapi(200),
    ],
    'api.finance_delete_transaction' => [
        'method' => 'DELETE', 'uri' => '/api/v1/finance/transactions/{transaction}', 'auth' => 'bearer', 'scopes' => $delete,
        'params' => $fapiExpense, 'expect' => $fapi(204),
    ],
    'api.finance_list_categories' => ['method' => 'GET', 'uri' => '/api/v1/finance/categories', 'auth' => 'bearer', 'scopes' => $read, 'expect' => $fapi(200)],
    'api.finance_create_category' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/categories', 'auth' => 'bearer', 'scopes' => $write,
        'data' => fn (): array => ['kind' => 'expense', 'name' => 'Matrix '.fake()->unique()->lexify('????')], 'expect' => $fapi(201),
    ],
    'api.finance_update_category' => [
        'method' => 'PATCH', 'uri' => '/api/v1/finance/categories/{category}', 'auth' => 'bearer', 'scopes' => $write,
        'params' => $fapiCategory, 'data' => fn (): array => ['name' => 'Renamed '.fake()->unique()->lexify('????')], 'expect' => $fapi(200),
    ],
    'api.finance_delete_category' => [
        'method' => 'DELETE', 'uri' => '/api/v1/finance/categories/{category}', 'auth' => 'bearer', 'scopes' => $delete,
        'params' => $fapiCategory, 'data' => fn (): array => ['move_to' => FinanceCategory::factory()->create()->id], 'expect' => $fapi(204),
    ],
    'api.finance_create_budget' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/budgets', 'auth' => 'bearer', 'scopes' => $write,
        'data' => function (array $users): array {
            FinanceAccount::factory()->withMembers($users['parent'])->create();

            return ['category_id' => FinanceCategory::factory()->create()->id, 'currency' => 'EUR', 'amount' => '250', 'from_month' => '2026-03'];
        },
        'expect' => $fapi(201),
    ],
    'api.finance_update_budget' => [
        'method' => 'PATCH', 'uri' => '/api/v1/finance/budgets/{budget}', 'auth' => 'bearer', 'scopes' => $write,
        'params' => $fapiBudget, 'data' => ['amount' => '300', 'from_month' => '2026-03'], 'expect' => $fapi(200),
    ],
    'api.finance_delete_budget' => [
        'method' => 'DELETE', 'uri' => '/api/v1/finance/budgets/{budget}', 'auth' => 'bearer', 'scopes' => $delete,
        'params' => $fapiBudget, 'data' => ['from_month' => '2026-03'], 'expect' => $fapi(204),
    ],
    'api.finance_list_recurring' => ['method' => 'GET', 'uri' => '/api/v1/finance/recurring', 'auth' => 'bearer', 'scopes' => $read, 'expect' => $fapi(200)],
    'api.finance_create_recurring' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/recurring', 'auth' => 'bearer', 'scopes' => $write,
        'data' => fn (array $users): array => [
            'account_id' => FinanceAccount::factory()->withMembers($users['parent'])->create()->id,
            'name' => 'Matrix rec', 'amount' => '30', 'starts_on' => '2026-05-01', 'recurrence' => ['kind' => 'monthly_day'],
        ],
        'expect' => $fapi(201),
    ],
    'api.finance_update_recurring' => [
        'method' => 'PATCH', 'uri' => '/api/v1/finance/recurring/{recurring}', 'auth' => 'bearer', 'scopes' => $write,
        'params' => $fapiRecurring, 'data' => ['name' => 'Changed'], 'expect' => $fapi(200),
    ],
    'api.finance_delete_recurring' => [
        'method' => 'DELETE', 'uri' => '/api/v1/finance/recurring/{recurring}', 'auth' => 'bearer', 'scopes' => $delete,
        'params' => $fapiRecurring, 'expect' => $fapi(204),
    ],
    'api.finance_record_bill' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/recurring/{recurring}/bills/record', 'auth' => 'bearer', 'scopes' => $write,
        'params' => $fapiOpenBill, 'data' => fn () => ['due_date' => $fapiToday(), 'amount' => '500,00'], 'expect' => $fapi(201),
    ],
    'api.finance_match_bill' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/recurring/{recurring}/bills/match', 'auth' => 'bearer', 'scopes' => $write,
        'params' => $fapiOpenBill,
        'data' => fn (array $users, array $params): array => [
            'due_date' => $fapiToday(),
            'transaction_id' => FinanceTransaction::factory()
                ->onAccount(FinanceAccount::query()->findOrFail(FinanceRecurring::query()->findOrFail($params['recurring'])->account_id))
                ->expense(50000)->create(['booked_on' => $fapiToday(), 'description' => 'Matrix payment'])->id,
        ],
        'expect' => $fapi(200),
    ],
    'api.finance_unmatch_bill' => [
        'method' => 'POST', 'uri' => '/api/v1/finance/recurring/{recurring}/bills/unmatch', 'auth' => 'bearer', 'scopes' => $write,
        'params' => $fapiOpenBill, 'data' => fn () => ['due_date' => $fapiToday()], 'expect' => $fapi(200),
    ],
];
