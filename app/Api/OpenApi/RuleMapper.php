<?php

namespace App\Api\OpenApi;

use App\Rules\HasTodoAccess;
use BackedEnum;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;
use LogicException;
use ReflectionProperty;

/**
 * Maps a capability's Laravel rules to a JSON Schema (OpenAPI 3.1). Only an allowlist of rules is understood:
 * a rule that is not listed throws, so a new rule fails the OpenApiTest instead of producing a wrong document.
 * Rules that only constrain behaviour on the server (existence, conditions) add nothing to the schema and are
 * listed in IGNORED on purpose.
 */
final class RuleMapper
{
    /** Rules that change nothing in the published shape. */
    private const IGNORED = ['bail', 'sometimes', 'exists', 'exclude_unless', 'required_with', 'required_if', 'prohibits', 'prohibited', 'distinct'];

    /**
     * @param  array<string, mixed>  $rules  rules keyed by field, dotted keys with * for nested arrays
     * @return array{type: string, properties: array<string, mixed>, required?: list<string>}
     */
    public function object(array $rules): array
    {
        $root = $this->node();
        foreach ($rules as $key => $rule) {
            $node = &$root;
            foreach (explode('.', (string) $key) as $segment) {
                if ($segment === '*') {
                    $node['item'] ??= $this->node();
                    $node = &$node['item'];
                } else {
                    $node['children'][$segment] ??= $this->node();
                    $node = &$node['children'][$segment];
                }
            }
            $this->apply($node, (array) $rule, (string) $key);
            unset($node);
        }

        return $this->finish($root, true);
    }

    /** @return array<string, mixed> */
    private function node(): array
    {
        return ['rules' => [], 'children' => [], 'item' => null, 'required' => false, 'nullable' => false, 'sometimes' => false, 'values' => null, 'array' => false];
    }

    /** @param array<string, mixed> $node @param list<mixed> $rules */
    private function apply(array &$node, array $rules, string $key): void
    {
        foreach ($rules as $rule) {
            if ($rule instanceof Enum) {
                $type = (new ReflectionProperty($rule, 'type'))->getValue($rule);
                if (! is_string($type) || ! is_subclass_of($type, BackedEnum::class)) {
                    throw new LogicException("Unmappable enum rule on {$key}");
                }
                $node['values'] = array_map(fn ($c) => $c->value, $type::cases());

                continue;
            }
            if ($rule instanceof In) {
                $values = (new ReflectionProperty($rule, 'values'))->getValue($rule);
                $node['values'] = array_values(array_map(fn ($v) => $v instanceof BackedEnum ? $v->value : $v, (array) $values));

                continue;
            }
            if ($rule instanceof HasTodoAccess) {
                continue;
            }
            if (! is_string($rule)) {
                throw new LogicException('Unmappable rule object '.(is_object($rule) ? $rule::class : gettype($rule))." on {$key}");
            }
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
            if (! in_array($name, [...self::IGNORED, 'required', 'present', 'nullable', 'string', 'integer', 'numeric', 'boolean', 'array', 'date', 'date_format', 'email', 'url', 'uuid', 'in', 'min', 'max', 'between', 'size', 'gt', 'file', 'image', 'mimes', 'regex'], true)) {
                throw new LogicException("Unmapped validation rule '{$rule}' on '{$key}': teach App\\Api\\OpenApi\\RuleMapper about it");
            }
            if ($name === 'in') {
                $node['values'] = array_map(fn ($v) => trim($v, '"'), explode(',', (string) $arg));
            } elseif ($name === 'required' || $name === 'present') {
                $node['required'] = true;
            } elseif ($name === 'nullable') {
                $node['nullable'] = true;
            } elseif ($name === 'sometimes') {
                $node['sometimes'] = true;
            } elseif ($name === 'distinct') {
                $node['rules'][] = ['distinct', null];
            } elseif (! in_array($name, self::IGNORED, true)) {
                $node['rules'][] = [$name, $arg];
            }
        }
    }

    /** @param array<string, mixed> $node @return array<string, mixed> */
    private function finish(array $node, bool $root = false): array
    {
        $names = array_column($node['rules'], 0);
        $get = fn (string $n) => collect($node['rules'])->first(fn ($r) => $r[0] === $n)[1] ?? null;
        $type = match (true) {
            $node['children'] !== [] || $root => 'object',
            $node['item'] !== null || in_array('array', $names, true) => 'array',
            in_array('integer', $names, true) => 'integer',
            in_array('numeric', $names, true) => 'number',
            in_array('boolean', $names, true) => 'boolean',
            default => 'string',
        };
        $schema = ['type' => $type];

        if ($type === 'object') {
            $schema['properties'] = [];
            $required = [];
            foreach ($node['children'] as $name => $child) {
                $schema['properties'][$name] = $this->finish($child);
                if ($child['required'] && ! $child['sometimes']) {
                    $required[] = $name;
                }
            }
            if ($required !== []) {
                $schema['required'] = $required;
            }

            return $this->nullable($schema, $node);
        }
        if ($type === 'array') {
            $schema['items'] = $node['item'] !== null ? $this->finish($node['item']) : new \stdClass;
            if (in_array('distinct', $names, true) || in_array('distinct', array_column($node['item']['rules'] ?? [], 0), true)) {
                $schema['uniqueItems'] = true;
            }
        }
        if ($node['values'] !== null) {
            $schema['enum'] = $node['values'];
        }
        $format = match (true) {
            in_array('email', $names, true) => 'email',
            in_array('url', $names, true) => 'uri',
            in_array('uuid', $names, true) => 'uuid',
            in_array('date', $names, true) => 'date-time',
            in_array('file', $names, true), in_array('image', $names, true) => 'binary',
            default => null,
        };
        if ($format !== null && $type === 'string') {
            $schema['format'] = $format;
        }
        if (($f = $get('date_format')) !== null) {
            $schema['description'] = "Date in PHP format {$f}";
        }
        if (($m = $get('mimes')) !== null) {
            $schema['description'] = "File type: {$m}";
        }
        if (($r = $get('regex')) !== null && $type === 'string') {
            $schema['pattern'] = $this->pattern((string) $r);
        }
        $this->bounds($schema, $type, $get);

        return $this->nullable($schema, $node);
    }

    /** @param array<string, mixed> $schema @param callable(string): ?string $get */
    private function bounds(array &$schema, string $type, callable $get): void
    {
        [$min, $max] = match ($type) {
            'string' => ['minLength', 'maxLength'],
            'array' => ['minItems', 'maxItems'],
            default => ['minimum', 'maximum'],
        };
        $isFile = ($schema['format'] ?? null) === 'binary';
        if ($isFile) {
            // Laravel sizes files in kilobytes.
            foreach (['min' => 'min', 'max' => 'max'] as $rule => $word) {
                if (($v = $get($rule)) !== null) {
                    $schema['description'] = trim(($schema['description'] ?? '')." {$word} {$v} KB");
                }
            }

            return;
        }
        if (($v = $get('min')) !== null) {
            $schema[$min] = $this->number($v);
        }
        if (($v = $get('max')) !== null) {
            $schema[$max] = $this->number($v);
        }
        if (($v = $get('between')) !== null) {
            [$a, $b] = explode(',', $v);
            $schema[$min] = $this->number($a);
            $schema[$max] = $this->number($b);
        }
        if (($v = $get('size')) !== null) {
            $schema[$min] = $schema[$max] = $this->number($v);
        }
        if (($v = $get('gt')) !== null && in_array($type, ['integer', 'number'], true)) {
            $schema['exclusiveMinimum'] = $this->number($v);
        }
    }

    private function number(string $v): int|float
    {
        return str_contains($v, '.') ? (float) $v : (int) $v;
    }

    /** @param array<string, mixed> $schema @param array<string, mixed> $node @return array<string, mixed> */
    private function nullable(array $schema, array $node): array
    {
        if ($node['nullable']) {
            $schema['type'] = [$schema['type'], 'null'];
        }

        return $schema;
    }

    /** Strips the PHP delimiters and flags from a regex rule. */
    private function pattern(string $regex): string
    {
        $delimiter = $regex[0] ?? '/';
        $end = strrpos($regex, $delimiter);

        return $end === false || $end === 0 ? $regex : substr($regex, 1, $end - 1);
    }
}
