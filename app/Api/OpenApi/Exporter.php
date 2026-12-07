<?php

namespace App\Api\OpenApi;

use App\Api\ApiDenied;
use App\Api\ApiResource;
use App\Api\Capability;
use App\Api\CapabilityRegistry;
use App\Api\Idempotency;
use LogicException;

/**
 * Builds the OpenAPI 3.1 description from the capability registry and the resources' schema() only (no controller
 * reflection), so the document cannot say anything the registry does not. Deterministic: the same registry gives the same bytes.
 */
final class Exporter
{
    private const TEXT = 'application/json';

    public function __construct(private readonly CapabilityRegistry $registry, private readonly RuleMapper $mapper) {}

    /** @return array<string, mixed> */
    public function build(): array
    {
        $paths = [];
        $schemas = [];
        foreach ($this->registry->all() as $capability) {
            $path = '/'.ltrim($capability->uri, '/');
            $paths[$path][strtolower($capability->method)] = $this->operation($capability, $schemas);
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Family Hub API',
                'version' => 'v1',
                'description' => 'REST API of the family hub. Every operation is a capability: the same definition drives the routes and this description. Authenticate with a personal access token as a Bearer token; a token can never do more than the member who created it.',
            ],
            'servers' => [['url' => '/api/v1']],
            'security' => [['bearerAuth' => []]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT']],
                'schemas' => ['Error' => $this->errorSchema()] + $schemas,
                'responses' => $this->errorResponses(),
            ],
        ];
    }

    public function json(): string
    {
        return json_encode($this->build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /** @param array<string, mixed> $schemas @return array<string, mixed> */
    private function operation(Capability $c, array &$schemas): array
    {
        $op = [
            'operationId' => $c->name,
            'summary' => ucfirst(str_replace('_', ' ', $c->name)),
            'description' => $c->description,
            'tags' => [$c->module?->value ?? 'meta'],
            'security' => [['bearerAuth' => $c->requiredScopes()]],
            'x-scopes' => $c->requiredScopes(),
            'x-required-level' => $c->level->label(),
            'x-read-only' => $c->readOnly,
            'x-destructive' => $c->destructive,
            'x-sensitive' => $c->isSensitive(),
            'x-throttle' => $c->throttle,
        ];

        $parameters = [];
        foreach ($c->params as $name => $type) {
            $parameters[] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => $type === 'uuid' ? ['type' => 'string', 'format' => 'uuid'] : ['type' => 'integer']];
        }

        if ($c->rules !== []) {
            $object = $this->mapper->object($c->rules);
            if ($c->method === 'GET') {
                $required = $object['required'] ?? [];
                foreach ($object['properties'] as $name => $schema) {
                    $parameters[] = ['name' => $name, 'in' => 'query', 'required' => in_array($name, $required, true), 'schema' => $schema];
                }
            } else {
                $media = $this->hasFile($object) ? 'multipart/form-data' : self::TEXT;
                $op['requestBody'] = ['required' => ($object['required'] ?? []) !== [], 'content' => [$media => ['schema' => $object]]];
            }
        }
        if (Idempotency::accepted($c)) {
            $parameters[] = ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => false, 'description' => 'A unique value you choose for this action (8 to 80 characters: letters, digits, . _ : -). Send the same value when you retry the same request: the stored result is returned and nothing runs twice. The same value with a different request is refused with 409 idempotency_conflict; while the first request still runs, 409 idempotency_in_progress.', 'schema' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 80, 'pattern' => '^[A-Za-z0-9._:-]+$']];
        }
        if ($parameters !== []) {
            $op['parameters'] = $parameters;
        }

        $op['responses'] = $this->responses($c, $schemas);

        return $op;
    }

    /** @param array<string, mixed> $schema */
    private function hasFile(array $schema): bool
    {
        if (($schema['format'] ?? null) === 'binary') {
            return true;
        }
        foreach (['properties' => true, 'items' => false] as $key => $many) {
            $inner = $schema[$key] ?? null;
            if (! is_array($inner)) {
                continue;
            }
            foreach ($many ? $inner : [$inner] as $child) {
                if (is_array($child) && $this->hasFile($child)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param array<string, mixed> $schemas @return array<string, mixed> */
    private function responses(Capability $c, array &$schemas): array
    {
        $ok = ['description' => 'Success'];
        if ($c->responseType === 'file') {
            $ok = ['description' => 'The file, sent as an attachment (type depends on the stored file)', 'content' => ['application/octet-stream' => ['schema' => ['type' => 'string', 'format' => 'binary']]]];
        } elseif ($c->successStatus === 204) {
            $ok = ['description' => 'Done, no content'];
        } else {
            $item = $c->resource !== null ? ['$ref' => '#/components/schemas/'.$this->register($c->resource, $schemas)] : ['type' => 'object'];
            $body = $this->envelope($c, $item);
            $ok = ['description' => $c->successStatus === 202 ? 'Accepted' : ($c->successStatus === 201 ? 'Created' : 'Success'), 'content' => [self::TEXT => ['schema' => $body]]];
        }

        $responses = [(string) $c->successStatus => $ok];
        foreach (['401' => 'Unauthorized', '403' => 'Forbidden', '404' => 'NotFound', '422' => 'ValidationFailed', '429' => 'TooManyRequests'] as $status => $name) {
            $responses[$status] = ['$ref' => '#/components/responses/'.$name];
        }

        if (Idempotency::accepted($c)) {
            $responses['409'] = ['description' => 'idempotency_conflict (the key was used for a different request) or idempotency_in_progress (the same request is still running; retry shortly)', 'content' => [self::TEXT => ['schema' => ['$ref' => '#/components/schemas/Error']]]];
        }

        return $responses;
    }

    /**
     * The success body of a capability with the resource schema inlined (no $ref), for MCP tool output schemas.
     * Null when there is no JSON body (204, file).
     *
     * @return array<string, mixed>|null
     */
    public function responseSchema(Capability $c): ?array
    {
        if ($c->responseType === 'file' || $c->successStatus === 204) {
            return null;
        }
        $item = $c->resource !== null ? $this->resourceSchema($c->resource) : ['type' => 'object'];

        return $this->envelope($c, $item);
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function envelope(Capability $c, array $item): array
    {
        $isList = $c->method === 'GET' && array_key_exists('limit', $c->rules);

        return $isList
            ? ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => $item], 'next_cursor' => ['type' => ['string', 'null']]], 'required' => ['data', 'next_cursor']]
            : ['type' => 'object', 'properties' => ['data' => $item], 'required' => ['data']];
    }

    /** @param class-string<ApiResource> $class @return array<string, mixed> */
    private function resourceSchema(string $class): array
    {
        $properties = [];
        foreach ($class::schema() as $field => $type) {
            $properties[$field] = $this->fieldType($type, $class, $field);
        }

        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties)];
    }

    /** @param class-string<ApiResource> $class @param array<string, mixed> $schemas */
    private function register(string $class, array &$schemas): string
    {
        $name = str_replace('Resource', '', substr(strrchr($class, '\\') ?: '\\'.$class, 1));
        $schema = $this->resourceSchema($class);
        if (isset($schemas[$name]) && $schemas[$name] !== $schema) {
            throw new LogicException("Two different resources share the schema name {$name} ({$class})");
        }
        $schemas[$name] = $schema;

        return $name;
    }

    /** @return array<string, mixed> */
    private function fieldType(string $type, string $class, string $field): array
    {
        $parts = explode('|', $type);
        foreach ($parts as $part) {
            if (! in_array($part, ['string', 'integer', 'number', 'boolean', 'array', 'object', 'null'], true)) {
                throw new LogicException("Unmapped resource type '{$type}' on {$class}::{$field}");
            }
        }

        return ['type' => count($parts) === 1 ? $parts[0] : $parts];
    }

    /** @return array<string, mixed> */
    private function errorSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['error'],
            'properties' => ['error' => [
                'type' => 'object',
                'required' => ['code', 'message'],
                'properties' => [
                    'code' => ['type' => 'string', 'enum' => array_keys(ApiDenied::STATUS)],
                    'message' => ['type' => 'string'],
                    'errors' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'details' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'machine-readable context for some refusals, never input values'],
                ],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function errorResponses(): array
    {
        $error = fn (string $description) => ['description' => $description, 'content' => [self::TEXT => ['schema' => ['$ref' => '#/components/schemas/Error']]]];

        return [
            'Unauthorized' => $error('Missing, invalid, expired or revoked token (code unauthenticated)') + ['headers' => ['WWW-Authenticate' => ['schema' => ['type' => 'string']]]],
            'Forbidden' => $error('Not allowed: api_disabled, api_sensitive_disabled, insufficient_scope (WWW-Authenticate names the scopes) or forbidden'),
            'NotFound' => $error('Not found, also used for something the token holder may not see'),
            'ValidationFailed' => $error('Input rejected (code validation_failed, errors holds message keys)'),
            'TooManyRequests' => $error('Rate limit reached (code too_many_requests, Retry-After header)'),
        ];
    }
}
