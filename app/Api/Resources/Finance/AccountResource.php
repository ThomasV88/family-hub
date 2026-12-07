<?php

namespace App\Api\Resources\Finance;

use App\Api\ApiResource;

/**
 * Masked account: what the web account list shows (name, type, currency, balance). Allowlist only: no account or card
 * number, no member list, nothing else is ever copied from the account row.
 */
final class AccountResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'string',
            'name' => 'string',
            'type' => 'string',
            'currency' => 'string',
            'balance_minor' => 'string',
        ];
    }

    /** @return array<string, mixed> */
    public static function make(object $account, string $balanceMinor): array
    {
        return [
            'id' => (string) $account->id,
            'name' => (string) $account->name,
            'type' => (string) $account->type,
            'currency' => (string) $account->currency,
            'balance_minor' => $balanceMinor,
        ];
    }
}
