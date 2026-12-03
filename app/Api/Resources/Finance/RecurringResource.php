<?php

namespace App\Api\Resources\Finance;

use App\Api\ApiResource;
use App\Tasks\TaskRecurrence;

/** Recurring payments and their occurrences, as the web recurring page shows them. */
final class RecurringResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'string',
            'name' => 'string',
            'expected_minor' => 'string',
            'currency' => 'string',
            'account_id' => 'string',
            'category_id' => 'string|null',
            'pattern' => 'object|null',
            'starts_on' => 'string',
            'ends_on' => 'string|null',
            'text_hint' => 'string|null',
            'tolerance_minor' => 'string',
            'window_days' => 'integer',
        ];
    }

    /** @param  object  $r  a RecurringQuery row (r.* plus the account currency) */
    public static function make(object $r): array
    {
        return [
            'id' => (string) $r->id,
            'name' => (string) $r->name,
            'expected_minor' => (string) $r->expected_amount_minor,
            'currency' => (string) $r->currency,
            'account_id' => (string) $r->account_id,
            'category_id' => $r->category_id,
            'pattern' => self::pattern((string) $r->recurrence_rule),
            'starts_on' => substr((string) $r->starts_on, 0, 10),
            'ends_on' => $r->ends_on === null ? null : substr((string) $r->ends_on, 0, 10),
            'text_hint' => $r->text_hint,
            'tolerance_minor' => (string) $r->tolerance_minor,
            'window_days' => (int) $r->window_days,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function pattern(string $rule): ?array
    {
        $p = TaskRecurrence::stored($rule);
        if ($p === null) {
            return null;
        }
        $out = ['kind' => $p->kind, 'interval' => $p->interval];
        if ($p->unit !== null) {
            $out['unit'] = $p->unit;
        }
        if ($p->kind === 'weekly') {
            $out['weekdays'] = $p->weekdays;
        }
        if ($p->monthDay !== null) {
            $out['monthDay'] = $p->monthDay;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $o  a RecurringQuery occurrence
     * @return array<string, mixed>
     */
    public static function occurrence(array $o): array
    {
        $m = $o['match'];

        return [
            'recurring_id' => $o['recurringId'],
            'name' => $o['name'],
            'due_date' => $o['dueDate'],
            'expected_minor' => $o['expectedMinor'],
            'currency' => $o['currency'],
            'account_id' => $o['accountId'],
            'account_name' => $o['accountName'],
            'category_id' => $o['categoryId'],
            'status' => $o['status'],
            'match' => $m === null ? null : [
                'transaction_id' => $m['transactionId'],
                'description' => $m['description'],
                'booked_on' => $m['bookedOn'],
                'amount_minor' => $m['amountMinor'],
                'account_name' => $m['accountName'],
                'difference_minor' => $m['differenceMinor'],
                'matched_by' => $m['matchedBy'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $b  a stillToPay block
     * @return array<string, mixed>
     */
    public static function stillToPay(array $b): array
    {
        return [
            'currency' => $b['currency'],
            'sum_minor' => $b['sumMinor'],
            'count' => $b['count'],
            'overdue_count' => $b['overdueCount'],
            'next' => array_map(fn (array $o) => self::occurrence($o), $b['next']),
        ];
    }
}
