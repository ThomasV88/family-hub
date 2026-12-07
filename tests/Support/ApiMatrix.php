<?php

namespace Tests\Support;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\ApiScopes;
use App\Api\Capability;

/**
 * The literal role x module level table for the API matrix (ApiMatrixTest), copied BY HAND from App\Access\Preset.
 * Literal on purpose: it is never derived from code, so a preset change must be made here too and cannot pass silently.
 * `admin` and `noGrants` hold no module grants at all (administration is separate from content).
 * The `guest` role is no user (401) and is not part of this table.
 */
final class ApiMatrix
{
    /** @var array<string, array<string, string>> role => module => none|view|edit */
    private const LEVELS = [
        'admin' => ['todo' => 'none', 'wishlist' => 'none', 'finance' => 'none', 'health' => 'none', 'shopping' => 'none', 'recipes' => 'none'],
        'parent' => ['todo' => 'edit', 'wishlist' => 'edit', 'finance' => 'edit', 'health' => 'none', 'shopping' => 'edit', 'recipes' => 'edit'],
        'child' => ['todo' => 'edit', 'wishlist' => 'edit', 'finance' => 'none', 'health' => 'none', 'shopping' => 'edit', 'recipes' => 'edit'],
        'grandparent' => ['todo' => 'edit', 'wishlist' => 'edit', 'finance' => 'none', 'health' => 'none', 'shopping' => 'edit', 'recipes' => 'edit'],
        'guestPreset' => ['todo' => 'view', 'wishlist' => 'none', 'finance' => 'none', 'health' => 'none', 'shopping' => 'view', 'recipes' => 'view'],
        'noGrants' => ['todo' => 'none', 'wishlist' => 'none', 'finance' => 'none', 'health' => 'none', 'shopping' => 'none', 'recipes' => 'none'],
    ];

    /** @return list<string> the signed-in roles */
    public static function roles(): array
    {
        return array_keys(self::LEVELS);
    }

    public static function level(string $role, string $module): string
    {
        return self::LEVELS[$role][$module];
    }

    /** True when the role holds at least $needed on the module. */
    public static function allows(string $role, string $module, AccessLevel $needed): bool
    {
        $rank = ['none' => 0, 'view' => 1, 'edit' => 2];

        return $rank[self::level($role, $module)] >= $needed->value;
    }

    /** True when the role has the primary level and every secondary module level of the capability. */
    public static function roleMayRun(string $role, Capability $cap): bool
    {
        if ($cap->module !== null && ! self::allows($role, $cap->module->value, $cap->level)) {
            return false;
        }
        foreach ($cap->secondaryModules as $module => $level) {
            if (! self::allows($role, $module, $level)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every scope the capability needs: its own, the delete grant when destructive, and the read/write scope of each
     * secondary module at the level it requires.
     *
     * @return list<string>
     */
    public static function scopesFor(Capability $cap): array
    {
        $scopes = $cap->requiredScopes();
        foreach ($cap->secondaryModules as $module => $level) {
            $m = Module::from($module);
            $scopes[] = $level === AccessLevel::Edit ? ApiScopes::write($m) : ApiScopes::read($m);
        }

        return array_values(array_unique($scopes));
    }

    /** A scope set that holds nothing of the capability's modules (primary and secondary). @return list<string> */
    public static function foreignScopes(Capability $cap): array
    {
        $used = [$cap->module?->value, ...array_keys($cap->secondaryModules)];
        $other = array_values(array_filter(Module::cases(), fn (Module $m) => ! in_array($m->value, $used, true)));

        return [ApiScopes::read($other[0])];
    }

    /** The one place that turns a capability uri into a requestable path: int -> 999999, uuid -> a fixed v4 uuid. */
    public static function path(Capability $cap): string
    {
        $uri = $cap->uri;
        foreach ($cap->params as $name => $type) {
            $uri = str_replace('{'.$name.'}', $type === 'uuid' ? '00000000-0000-4000-8000-000000000000' : '999999', $uri);
        }

        return '/api/v1/'.ltrim($uri, '/');
    }
}
