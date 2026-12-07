<?php

namespace App\Api\Capabilities\Finance;

use App\Api\Resources\Finance\TransactionResource;
use App\Finance\Queries\AccountQuery;
use App\Finance\Queries\TransactionQuery;
use App\Finance\Transactions\TransactionPresenter;
use App\Finance\Viewer;
use App\Models\User;

/** Shared bits of the finance handlers: the viewer, the month and account inputs, and the transaction answer. */
class FinanceView
{
    public const MONTH_RULE = 'regex:/^(19|20)\d{2}-(0[1-9]|1[0-2])$/';

    public function __construct(
        private readonly AccountQuery $accounts,
        private readonly TransactionQuery $transactions,
        private readonly TransactionPresenter $presenter,
    ) {}

    public function viewer(User $user): Viewer
    {
        return Viewer::for($user);
    }

    /** @param  array<string, mixed>  $input */
    public function month(array $input): string
    {
        return is_string($input['month'] ?? null) ? $input['month'] : now((string) config('family.timezone'))->format('Y-m');
    }

    /** The visible account of ?account=; a hidden or unknown account is a 404, the same as an unknown id. @param  array<string, mixed>  $input */
    public function accountId(Viewer $viewer, array $input): ?string
    {
        $id = $input['account'] ?? null;
        if (! is_string($id) || $id === '') {
            return null;
        }
        $account = $this->accounts->findVisible($viewer, $id);
        abort_if($account === null, 404);

        return (string) $account->id;
    }

    /** @return array<string, string> visible account id => name */
    public function accountNames(Viewer $viewer): array
    {
        return $this->accounts->visible($viewer)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** @return array<string, mixed>|null */
    public function transaction(Viewer $viewer, string $id): ?array
    {
        $row = $this->transactions->panel($viewer, $id);

        return $row === null ? null : TransactionResource::make($this->presenter->panel($row, $this->accountNames($viewer), $viewer->canEdit()));
    }
}
