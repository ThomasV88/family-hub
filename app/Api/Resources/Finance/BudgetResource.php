<?php

namespace App\Api\Resources\Finance;

use App\Api\ApiResource;

final class BudgetResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return [
            'id' => 'string',
            'category_id' => 'string',
            'currency' => 'string',
            'limit_minor' => 'string|null',
            'effective_from' => 'string',
            'spent_minor' => 'string',
            'percent' => 'integer',
            'state' => 'string',
            'over_minor' => 'string|null',
        ];
    }

    /**
     * @param  array<string, mixed>  $b  a BudgetQuery::forMonth() row (progress for the month)
     * @return array<string, mixed>
     */
    public static function progress(array $b, string $currency): array
    {
        return [
            'id' => $b['id'],
            'category_id' => $b['categoryId'],
            'currency' => $currency,
            'limit_minor' => $b['limitMinor'],
            'effective_from' => $b['effectiveFrom'],
            'spent_minor' => $b['spentMinor'],
            'percent' => $b['percent'],
            'state' => $b['state'],
            'over_minor' => $b['overMinor'],
        ];
    }

    /** @return array<string, mixed> the stored limit version, without progress */
    public static function make(object $budget): array
    {
        return [
            'id' => (string) $budget->id,
            'category_id' => (string) $budget->category_id,
            'currency' => (string) $budget->currency,
            'limit_minor' => $budget->amount_minor === null ? null : (string) $budget->amount_minor,
            'effective_from' => substr((string) $budget->effective_from, 0, 7),
        ];
    }
}
