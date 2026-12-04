<?php

use App\Access\AccessLevel;
use App\Access\Module;
use App\Api\ApiFile;
use App\Api\ApiResource;
use App\Api\ApiScopes;
use App\Api\Capability;
use App\Api\CapabilityHandler;
use App\Api\CapabilityRegistry;
use App\Models\User;
use Tests\TestCase;

uses(TestCase::class);

// Guard rules for every capability definition. Module plans only add capabilities; this file stays as is.

class IntegrityOkHandler implements CapabilityHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        return [];
    }
}

class IntegrityOkResource implements ApiResource
{
    public static function schema(): array
    {
        return [];
    }
}

final class RegistryIntegrity
{
    /**
     * @param  list<Capability>  $caps
     * @return list<string> "rule: capability name"
     */
    public static function violations(array $caps): array
    {
        $out = [];
        $names = [];
        $paths = [];
        $add = function (string $rule, Capability $c) use (&$out) {
            $out[] = $rule.': '.$c->name;
        };

        foreach ($caps as $c) {
            $names[$c->name] = ($names[$c->name] ?? 0) + 1;
            $key = $c->method.' '.$c->path();
            $paths[$key] = ($paths[$key] ?? 0) + 1;

            if (! preg_match('/^[a-z]+(_[a-z0-9]+)+$/', $c->name)) {
                $add('name_format', $c);
            }
            $prefix = ($c->module?->value ?? 'api').'_';
            if (! str_starts_with($c->name, $prefix)) {
                $add('name_prefix', $c);
            }

            foreach ($c->scopes as $scope) {
                if (! ApiScopes::isKnown($scope)) {
                    $add('scope_unknown', $c);
                } elseif ($scope === '*' || $scope === ApiScopes::DELETE) {
                    $add('scope_reserved', $c);
                } else {
                    $owner = explode(':', $scope)[0];
                    $allowed = array_merge($c->module ? [$c->module->value] : [], array_keys($c->secondaryModules));
                    if (! in_array($owner, $allowed, true)) {
                        $add('scope_module', $c);
                    }
                }
            }

            if ($c->module !== null) {
                if ($c->readOnly) {
                    $readOk = $c->level === AccessLevel::View && $c->method === 'GET';
                    foreach ($c->scopes as $scope) {
                        $readOk = $readOk && (str_ends_with($scope, ':read') || $scope === ApiScopes::DOCUMENTS);
                    }
                    if (! $readOk) {
                        $add('read_only_shape', $c);
                    }
                } else {
                    $writes = array_filter($c->scopes, fn (string $s) => str_ends_with($s, ':write'));
                    // A cross-module write (recipe -> shopping list) may keep the primary module at the web gate's level when
                    // the written module is a secondary module required at Edit and the write scope belongs to it.
                    $secondaryEdit = array_filter($writes, fn (string $s) => ($c->secondaryModules[explode(':', $s)[0]] ?? null) === AccessLevel::Edit);
                    if (($c->level !== AccessLevel::Edit && $secondaryEdit === []) || $writes === []) {
                        $add('write_shape', $c);
                    }
                }
            }

            if ($c->destructive && (! in_array($c->method, ['DELETE', 'POST'], true) || $c->readOnly)) {
                $add('destructive_shape', $c);
            }
            if (! in_array($c->throttle, ['default', 'sensitive', 'ai'], true)) {
                $add('throttle_unknown', $c);
            }
            if ($c->isSensitive() && ! in_array($c->throttle, ['sensitive', 'ai'], true)) {
                $add('throttle_sensitive', $c);
            }
            if (! class_exists($c->handler) || ! is_subclass_of($c->handler, CapabilityHandler::class)) {
                $add('handler', $c);
            }
            if ($c->responseType === 'file' && (! $c->readOnly || $c->method !== 'GET')) {
                $add('file_shape', $c);
            }
            if ($c->resource !== null && (! class_exists($c->resource) || ! is_subclass_of($c->resource, ApiResource::class))) {
                $add('resource', $c);
            }
            if ($c->description === '' || mb_strlen($c->description) > 300 || str_contains($c->description, '{')) {
                $add('description', $c);
            }
            if ($c->covers === [] && mb_strlen((string) $c->coversReason) < 15) {
                $add('covers_reason', $c);
            }

            preg_match_all('/\{([a-zA-Z_]+)\}/', $c->uri, $m);
            $inUri = $m[1];
            sort($inUri);
            $keys = array_keys($c->params);
            sort($keys);
            if ($inUri !== $keys) {
                $add('params_uri', $c);
            }
        }

        foreach ($caps as $c) {
            if ($names[$c->name] > 1) {
                $add('name_unique', $c);
            }
            if ($paths[$c->method.' '.$c->path()] > 1) {
                $add('path_unique', $c);
            }
        }

        return array_values(array_unique($out));
    }
}

function integrityCap(array $over = []): Capability
{
    return new Capability(...array_merge([
        'name' => 'todo_list_tasks',
        'module' => Module::Todo,
        'method' => 'GET',
        'uri' => 'tasks',
        'scopes' => ['todo:read'],
        'level' => AccessLevel::View,
        'handler' => IntegrityOkHandler::class,
        'description' => 'List the tasks the user can see.',
        'readOnly' => true,
        'covers' => ['todo.index'],
    ], $over));
}

it('accepts every registered capability', function () {
    expect(RegistryIntegrity::violations(app(CapabilityRegistry::class)->all()))->toBe([]);
});

it('is deterministic, serialisable and finds nothing unknown', function () {
    $registry = app(CapabilityRegistry::class);

    expect($registry->all())->toEqual($registry->all());
    expect(fn () => serialize($registry->all()))->not->toThrow(Throwable::class);
    expect($registry->find('no_such_capability'))->toBeNull();
});

it('accepts a valid definition', function () {
    expect(RegistryIntegrity::violations([integrityCap()]))->toBe([]);
});

it('reports each violation', function (string $rule, array $override) {
    $caps = [integrityCap($override)];
    if ($rule === 'name_unique' || $rule === 'path_unique') {
        $caps[] = integrityCap($override);
    }

    expect(RegistryIntegrity::violations($caps))->toContain($rule.': '.($override['name'] ?? 'todo_list_tasks'));
})->with([
    'name_format' => ['name_format', ['name' => 'Todo']],
    'name_prefix' => ['name_prefix', ['name' => 'shopping_list_tasks']],
    'name_unique' => ['name_unique', []],
    'path_unique' => ['path_unique', []],
    'scope_unknown' => ['scope_unknown', ['scopes' => ['todo:admin']]],
    'scope_reserved' => ['scope_reserved', ['scopes' => ['todo:read', 'delete']]],
    'scope_module' => ['scope_module', ['scopes' => ['finance:read']]],
    'read_only_shape' => ['read_only_shape', ['method' => 'POST']],
    'write_shape' => ['write_shape', ['readOnly' => false, 'level' => AccessLevel::Edit, 'method' => 'POST']],
    'destructive_shape' => ['destructive_shape', ['destructive' => true]],
    'throttle_unknown' => ['throttle_unknown', ['throttle' => 'fast']],
    'throttle_sensitive' => ['throttle_sensitive', [
        'name' => 'finance_list_accounts', 'module' => Module::Finance, 'scopes' => ['finance:read'],
    ]],
    'handler' => ['handler', ['handler' => 'App\\Nope']],
    'file_shape' => ['file_shape', ['responseType' => 'file', 'readOnly' => false]],
    'resource' => ['resource', ['resource' => stdClass::class]],
    'description_empty' => ['description', ['description' => '']],
    'description_brace' => ['description', ['description' => 'List {tasks}']],
    'covers_reason' => ['covers_reason', ['covers' => [], 'coversReason' => 'short']],
    'params_uri' => ['params_uri', ['uri' => 'tasks/{task}']],
]);

it('lets a resource implementing ApiResource and a covers reason pass', function () {
    expect(RegistryIntegrity::violations([
        integrityCap(['resource' => IntegrityOkResource::class, 'covers' => [], 'coversReason' => 'Meta endpoint without a web page']),
    ]))->toBe([]);
});
