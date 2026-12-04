<?php

namespace App\Api;

use App\Access\Module;

/**
 * The published scope vocabulary of the REST API (TOK-06). Generated from Module, so a new module cannot be
 * forgotten. Scope names are public contract: never rename one.
 */
final class ApiScopes
{
    public const DOCUMENTS = 'health:documents';

    public const DELETE = 'delete';

    /** The single OAuth scope of /mcp. Registered with Passport for OAuth clients only; never a personal-token scope. */
    public const MCP_USE = 'mcp:use';

    public static function read(Module $module): string
    {
        return $module->value.':read';
    }

    public static function write(Module $module): string
    {
        return $module->value.':write';
    }

    /** @return list<string> */
    public static function forModule(Module $module): array
    {
        $scopes = [self::read($module), self::write($module)];
        if ($module === Module::Health) {
            $scopes[] = self::DOCUMENTS;
        }

        return $scopes;
    }

    /** @return list<string> */
    public static function all(): array
    {
        $scopes = [];
        foreach (self::modules() as $module) {
            array_push($scopes, ...self::forModule($module));
        }
        $scopes[] = self::DELETE;

        return $scopes;
    }

    /** Scopes of the sensitive modules (finance, health incl. documents): off by default, stricter limits. @return list<string> */
    public static function sensitive(): array
    {
        $scopes = [];
        foreach (self::modules() as $module) {
            if ($module->sensitive()) {
                array_push($scopes, ...self::forModule($module));
            }
        }

        return $scopes;
    }

    public static function isKnown(string $scope): bool
    {
        return in_array($scope, self::all(), true);
    }

    /** @return array<string, string> scope => English description (Passport::tokensCan input) */
    public static function descriptions(): array
    {
        $out = [];
        foreach (self::modules() as $module) {
            $name = ucfirst($module->value);
            $out[self::read($module)] = "Read {$name} data";
            $out[self::write($module)] = "Create and change {$name} data";
        }
        $out[self::DOCUMENTS] = 'Read health documents, files and extracted text, and run AI extraction';
        $out[self::DELETE] = 'Delete data in the modules the token can write to';

        // Keep the published order of all().
        return array_replace(array_flip(self::all()), $out);
    }

    /**
     * What Passport knows: the REST vocabulary plus `mcp:use`. isKnown() deliberately stays on all(), so a personal
     * token can never carry `mcp:use`.
     *
     * @return array<string, string>
     */
    public static function passportScopes(): array
    {
        return self::descriptions() + [self::MCP_USE => 'Use the Family Hub MCP server'];
    }

    /** @return list<Module> in the published order */
    private static function modules(): array
    {
        $order = [Module::Todo, Module::Shopping, Module::Recipes, Module::Wishlist, Module::Finance, Module::Health];

        return $order;
    }
}
