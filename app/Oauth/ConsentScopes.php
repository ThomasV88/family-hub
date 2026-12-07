<?php

namespace App\Oauth;

use App\Access\AccessGate;
use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\ApiScopes;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * What the consent screen offers and what approval may keep. Everything is computed from the member's LIVE module
 * levels: a toggle the level cannot use is unavailable and never ticked, and approve drops such scopes again server-side.
 */
class ConsentScopes
{
    /** Modules in the published scope order (same as ApiScopes). */
    public const MODULES = [Module::Todo, Module::Shopping, Module::Recipes, Module::Wishlist, Module::Finance, Module::Health];

    /** Ticked by default when available; finance and health never are. */
    private const DEFAULT_ON = [Module::Todo, Module::Shopping, Module::Recipes, Module::Wishlist];

    /**
     * @return array{modules: list<array<string, mixed>>, extras: array<string, array<string, mixed>>}
     */
    public static function catalogue(User $member): array
    {
        $gate = app(AccessGate::class);
        $modules = [];
        foreach (self::MODULES as $module) {
            $level = $gate->level($member, $module);
            $default = in_array($module, self::DEFAULT_ON, true);
            $canRead = $level->value >= AccessLevel::View->value;
            $canWrite = $level->value >= AccessLevel::Edit->value;
            $modules[] = [
                'key' => $module->value,
                'sensitive' => $module->sensitive(),
                'level' => $level->label(),
                'read' => ['scope' => ApiScopes::read($module), 'default' => $default && $canRead, 'available' => $canRead],
                'write' => ['scope' => ApiScopes::write($module), 'default' => $default && $canWrite, 'available' => $canWrite],
            ];
        }

        return [
            'modules' => $modules,
            'extras' => [
                'healthDocuments' => [
                    'scope' => ApiScopes::DOCUMENTS,
                    'default' => false,
                    'available' => $gate->level($member, Module::Health)->value >= AccessLevel::View->value,
                ],
                'delete' => ['scope' => ApiScopes::DELETE, 'default' => false],
            ],
        ];
    }

    /**
     * The scopes approval may keep (without `mcp:use`): known, usable at the live level, deduplicated, in published order.
     *
     * @param  array<mixed>  $chosen
     * @return list<string>
     *
     * @throws ValidationException
     */
    public static function validated(User $member, array $chosen): array
    {
        $usable = [];
        $catalogue = self::catalogue($member);
        foreach ($catalogue['modules'] as $row) {
            foreach (['read', 'write'] as $kind) {
                if ($row[$kind]['available']) {
                    $usable[] = $row[$kind]['scope'];
                }
            }
        }
        if ($catalogue['extras']['healthDocuments']['available']) {
            $usable[] = ApiScopes::DOCUMENTS;
        }
        $wantsDelete = in_array(ApiScopes::DELETE, $chosen, true);

        $kept = array_values(array_filter($usable, fn (string $scope) => in_array($scope, $chosen, true)));
        $writes = array_filter($kept, fn (string $s) => str_ends_with($s, ':write'));

        if ($kept === []) {
            throw ValidationException::withMessages(['scopes' => 'oauth.consent.error.no_modules']);
        }
        if ($wantsDelete) {
            if ($writes === []) {
                throw ValidationException::withMessages(['scopes' => 'oauth.consent.error.delete_needs_write']);
            }
            $kept[] = ApiScopes::DELETE;
        }

        return $kept;
    }

    /** Does this selection need a recent re-authentication (finance, health, documents or delete)? @param list<string> $scopes */
    public static function needsReauth(array $scopes): bool
    {
        return array_intersect($scopes, [...ApiScopes::sensitive(), ApiScopes::DELETE]) !== [];
    }
}
