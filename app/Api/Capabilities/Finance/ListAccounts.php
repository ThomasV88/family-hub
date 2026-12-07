<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\AccountResource;
use App\Finance\Queries\AccountQuery;
use App\Models\User;

/** The accounts the holder is a member of, masked: name, type, currency and balance as the web list shows them. */
class ListAccounts implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly AccountQuery $accounts) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $balances = $this->accounts->balances($viewer, now((string) config('family.timezone'))->toDateString());

        return ['data' => $this->accounts->visible($viewer)->map(
            fn ($a) => AccountResource::make($a, (string) ($balances[$a->id] ?? $a->opening_balance_minor)),
        )->values()->all()];
    }
}
