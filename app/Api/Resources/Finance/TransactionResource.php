<?php

namespace App\Api\Resources\Finance;

use App\Api\ApiResource;

/** Allowlist over TransactionPresenter::row()/panel(): amounts are minor units as strings with their currency. */
final class TransactionResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'string',
            'kind' => 'string',
            'amount_minor' => 'string',
            'currency' => 'string',
            'booked_on' => 'string',
            'description' => 'string|null',
            'category_id' => 'string|null',
            'account_id' => 'string',
            'account_name' => 'string|null',
            'transfer' => 'object|null',
            'source' => 'string',
            'matched_recurring_name' => 'string|null',
            'created_at' => 'string',
            'note' => 'string|null',
            'match' => 'object|null',
        ];
    }

    /**
     * @param  array<string, mixed>  $r  a presenter row, or panel (with note and match)
     * @return array<string, mixed>
     */
    public static function make(array $r): array
    {
        $out = [
            'id' => $r['id'],
            'kind' => $r['kind'],
            'amount_minor' => $r['amountMinor'],
            'currency' => $r['currency'],
            'booked_on' => $r['bookedOn'],
            'description' => $r['description'],
            'category_id' => $r['categoryId'],
            'account_id' => $r['accountId'],
            'account_name' => $r['accountName'],
            'transfer' => $r['transfer'] === null ? null : [
                'from_id' => $r['transfer']['fromId'],
                'from_name' => $r['transfer']['fromName'],
                'to_id' => $r['transfer']['toId'],
                'to_name' => $r['transfer']['toName'],
            ],
            'source' => $r['source'],
            'matched_recurring_name' => $r['matchedRecurringName'],
            'created_at' => $r['createdAt'],
        ];
        if (array_key_exists('note', $r)) {
            $out['note'] = $r['note'];
            $out['match'] = $r['match'] === null ? null : [
                'recurring_id' => $r['match']['recurringId'],
                'recurring_name' => $r['match']['recurringName'],
                'due_date' => $r['match']['dueDate'],
            ];
        }

        return $out;
    }
}
