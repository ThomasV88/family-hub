<?php

namespace App\Api\Resources\Finance;

use App\Api\ApiResource;

/**
 * An import batch as the web review page shows it: allowlist only. No raw CSV line, no row hash and no account or card
 * number is ever copied; the account is its id, name and currency.
 */
final class ImportBatchResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'string',
            'status' => 'string',
            'account_id' => 'string',
            'account_name' => 'string',
            'currency' => 'string',
            'counts' => 'object',
            'rows' => 'array',
            'result' => 'object|null',
        ];
    }

    /**
     * @param  array<string, mixed>  $batch  ImportFlow::batch()
     * @return array<string, mixed>
     */
    public static function make(array $batch): array
    {
        return [
            'id' => (string) $batch['id'],
            'status' => (string) $batch['status'],
            'account_id' => (string) $batch['accountId'],
            'account_name' => (string) $batch['accountName'],
            'currency' => (string) $batch['currency'],
            'counts' => $batch['counts'],
            'rows' => array_map(fn (array $r) => [
                'id' => (string) $r['id'],
                'row_no' => $r['rowNo'],
                'booked_on' => $r['bookedOn'],
                'description' => $r['description'],
                'counterparty' => $r['counterparty'],
                'amount_minor' => $r['amountMinor'],
                'kind' => $r['kind'],
                'state' => $r['state'],
                'error_code' => $r['errorCode'],
                'include' => $r['include'],
                'probable' => $r['probable'] === null ? null : [
                    'description' => $r['probable']['description'],
                    'booked_on' => $r['probable']['bookedOn'],
                    'amount_minor' => $r['probable']['amountMinor'],
                ],
                'match_name' => $r['matchName'],
            ], $batch['rows']),
            'result' => $batch['result'],
        ];
    }
}
