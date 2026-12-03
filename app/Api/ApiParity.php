<?php

namespace App\Api;

/**
 * The parity tripwire (CAP-04): every web route name is covered by a capability, excluded with a reason,
 * or pending for a named plan of phase 17. Data lives in app/Api/Parity/<area>.php, merged in a fixed order.
 * Phase 18 (MCP) reuses this class.
 */
final class ApiParity
{
    private const AREAS = [
        'core', 'todo', 'shopping', 'recipes', 'wishlist', 'finance', 'health-records', 'health-documents',
    ];

    /** @return array<string, string> route name => reason */
    public static function excluded(): array
    {
        return self::merge('excluded');
    }

    /** @return list<string> */
    public static function pending(): array
    {
        return array_keys(array_flip(self::merge('pending', list: true)));
    }

    /** @return list<string> web route names covered by registered capabilities */
    public static function covered(): array
    {
        $covered = [];
        foreach ((new CapabilityRegistry)->all() as $capability) {
            array_push($covered, ...$capability->covers);
        }

        return array_values(array_unique($covered));
    }

    /**
     * Pure comparison.
     *
     * @param  list<string>  $web  web route names (without api.*)
     * @param  list<string>  $covered
     * @param  array<string, string>  $excluded  name => reason
     * @param  list<string>  $pending
     * @return array{uncovered: list<string>, overlap: list<string>, stale: list<string>, short_reasons: list<string>}
     */
    public static function diff(array $web, array $covered, array $excluded, array $pending): array
    {
        $excludedNames = array_keys($excluded);
        $known = array_merge($covered, $excludedNames, $pending);

        $overlap = array_merge(
            array_intersect($covered, $excludedNames),
            array_intersect($covered, $pending),
            array_intersect($excludedNames, $pending),
        );

        return [
            'uncovered' => array_values(array_diff($web, $known)),
            'overlap' => array_values(array_unique($overlap)),
            'stale' => array_values(array_unique(array_diff($known, $web))),
            'short_reasons' => array_values(array_filter(
                $excludedNames,
                fn (string $name) => mb_strlen((string) $excluded[$name]) < 15,
            )),
        ];
    }

    /** @return array<string, string>|list<string> */
    private static function merge(string $key, bool $list = false): array
    {
        $out = [];
        foreach (self::AREAS as $area) {
            $data = require __DIR__.'/Parity/'.$area.'.php';
            $out = $list ? array_merge($out, $data[$key]) : $out + $data[$key];
        }

        return $out;
    }
}
