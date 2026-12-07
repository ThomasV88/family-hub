<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Api\Resources\Finance\RecurringResource;
use App\Finance\Queries\RecurringQuery;
use App\Models\User;

/** Recurring payments with the month calendar, overdue and next 30 days, as the web recurring page. */
class ListRecurring implements CapabilityHandler
{
    public function __construct(private readonly FinanceView $view, private readonly RecurringQuery $recurring) {}

    public function handle(User $user, array $input): array|ApiFile
    {
        $viewer = $this->view->viewer($user);
        $accountId = $this->view->accountId($viewer, $input);
        $month = $this->view->month($input);
        $upcoming = $this->recurring->upcoming($viewer, $accountId);
        $occ = fn (array $o) => RecurringResource::occurrence($o);

        return [
            'month' => $month,
            'items' => array_map(fn (object $r) => RecurringResource::make($r), $this->recurring->visible($viewer, $accountId)),
            'calendar' => array_map(fn (array $d) => ['date' => $d['date'], 'occurrences' => array_map($occ, $d['occurrences'])], $this->recurring->calendar($viewer, $month, $accountId)),
            'overdue' => array_map($occ, $upcoming['overdue']),
            'next30' => array_map($occ, $upcoming['next30']),
            'still_to_pay' => array_map(fn (array $b) => RecurringResource::stillToPay($b), $this->recurring->stillToPay($viewer, $month, $accountId)),
        ];
    }
}
