<?php

namespace App\Mcp;

use App\Access\Module;
use App\Api\Capability;
use App\Api\CapabilityRegistry;
use LogicException;

/**
 * Which capabilities are MCP tools: every capability that is not listed in app/Api/Parity/mcp-exclusions.php.
 * Fail closed: the hard invariants below are checked again on every call, so a capability that carries a file, an
 * upload, an AI run, a human attestation, a consent switch or a health delete can never become a tool by omission.
 */
final class McpExposure
{
    /** @var list<Capability>|null */
    private static ?array $cache = null;

    /** @return array<string, string> capability name => reason */
    public static function excluded(): array
    {
        return require base_path('app/Api/Parity/mcp-exclusions.php');
    }

    public static function isExposed(string $name): bool
    {
        foreach (self::capabilities() as $capability) {
            if ($capability->name === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<Capability>|null  $all  defaults to the registry (a parameter for tests)
     * @param  array<string, string>|null  $excluded  defaults to the manifest (a parameter for tests)
     * @return list<Capability> sorted by name
     */
    public static function capabilities(?array $all = null, ?array $excluded = null): array
    {
        $default = $all === null && $excluded === null;
        if ($default && self::$cache !== null) {
            return self::$cache;
        }

        $excluded ??= self::excluded();
        $exposed = array_values(array_filter(
            $all ?? (new CapabilityRegistry)->all(),
            fn (Capability $c) => ! array_key_exists($c->name, $excluded),
        ));
        usort($exposed, fn (Capability $a, Capability $b) => strcmp($a->name, $b->name));

        foreach ($exposed as $capability) {
            $broken = self::violation($capability);
            if ($broken !== null) {
                throw new LogicException("Capability {$capability->name} cannot be an MCP tool: {$broken}. List it in app/Api/Parity/mcp-exclusions.php.");
            }
        }

        return $default ? self::$cache = $exposed : $exposed;
    }

    /** Test helper: forget the memoised list. */
    public static function flush(): void
    {
        self::$cache = null;
    }

    /** The reason a capability may never be a tool, or null. Public so the parity test asserts the same rules. */
    public static function violation(Capability $c): ?string
    {
        if ($c->responseType === 'file') {
            return 'it returns a file';
        }
        if (self::hasFileRule($c->rules)) {
            return 'it accepts a file';
        }
        if ($c->throttle === 'ai') {
            return 'it is AI-throttled';
        }
        if (str_contains($c->name, '_verify_') || str_contains($c->name, '_ai_') || str_ends_with($c->name, '_consent')) {
            return 'it is a human attestation, AI or consent step';
        }
        if ($c->module === Module::Health && $c->destructive) {
            return 'it is a destructive health capability';
        }
        if (strlen($c->name) > 64 || preg_match('/^[a-z0-9_]+$/', $c->name) !== 1) {
            return 'its name is not a valid tool name';
        }
        if (mb_strlen($c->description) > 300) {
            return 'its description is longer than 300 characters';
        }

        return null;
    }

    /** @param  array<string, mixed>  $rules */
    private static function hasFileRule(array $rules): bool
    {
        foreach ($rules as $key => $rule) {
            // Upload capabilities declare the file as a field named file/image (RuleMapper publishes it as binary).
            if (array_intersect(explode('.', strtolower((string) $key)), ['file', 'files', 'image', 'images']) !== []) {
                return true;
            }
            foreach ((array) $rule as $part) {
                if (is_string($part)) {
                    foreach (explode('|', $part) as $token) {
                        $name = strtolower(explode(':', $token, 2)[0]);
                        if (in_array($name, ['file', 'image', 'mimes', 'mimetypes', 'extensions'], true)) {
                            return true;
                        }
                    }
                } elseif (is_object($part) && preg_match('/file|image/i', class_basename($part)) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
