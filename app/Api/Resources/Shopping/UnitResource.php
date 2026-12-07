<?php

namespace App\Api\Resources\Shopping;

use App\Api\ApiResource;

/** Read-only reference data. name is the label in the request locale (built-in units come from the language files). */
final class UnitResource implements ApiResource
{
    /** @return array<string, string> */
    public static function schema(): array
    {
        return ['id' => 'integer', 'key' => 'string|null', 'name' => 'string', 'built_in' => 'boolean'];
    }

    /**
     * @param  array<string, mixed>  $row  one row of SettingsPayload::for()['units']
     * @return array<string, mixed>
     */
    public static function make(array $row): array
    {
        $name = $row['builtIn']
            ? trans_choice('mail.shopping_list.units.'.$row['key'], 1)
            : (string) ($row['names'][app()->getLocale()] ?? $row['names']['en']);

        return ['id' => $row['id'], 'key' => $row['key'], 'name' => $name, 'built_in' => $row['builtIn']];
    }
}
