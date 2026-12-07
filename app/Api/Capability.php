<?php

namespace App\Api;

use App\Access\AccessLevel;
use App\Access\Module;

/**
 * The single definition of one API operation: input for REST routes now and MCP tools in phase 18.
 * Names are snake_case module_verb_object (meta: api_*), part of the published contract, never renamed.
 * Always construct with named arguments.
 */
final readonly class Capability
{
    /**
     * @param  list<string>  $scopes  all required
     * @param  array<string, mixed>  $rules  Laravel rules for body/query input
     * @param  array<string, string>  $params  route param => int|uuid
     * @param  class-string<CapabilityHandler>  $handler
     * @param  class-string<ApiResource>|null  $resource
     * @param  list<string>  $covers  web route names this capability covers
     * @param  array<string, string>  $auditIds  route/input key => audit meta key (record, subject, document)
     * @param  array<string, AccessLevel>  $secondaryModules  Module value => level also required
     * @param  string  $throttle  default|sensitive|ai
     * @param  string  $responseType  json|file
     */
    public function __construct(
        public string $name,
        public ?Module $module,
        public string $method,
        public string $uri,
        public array $scopes,
        public AccessLevel $level,
        public string $handler,
        public string $description,
        public array $rules = [],
        public array $params = [],
        public ?string $resource = null,
        public array $covers = [],
        public ?string $coversReason = null,
        public bool $readOnly = false,
        public bool $destructive = false,
        public string $throttle = 'default',
        public int $successStatus = 200,
        public array $auditIds = [],
        public array $secondaryModules = [],
        public string $responseType = 'json',
    ) {}

    public function routeName(): string
    {
        return 'api.'.$this->name;
    }

    public function path(): string
    {
        return '/api/v1/'.ltrim($this->uri, '/');
    }

    public function isSensitive(): bool
    {
        return $this->module?->sensitive() ?? false;
    }

    public function requiresDelete(): bool
    {
        return $this->destructive;
    }

    /** @return list<string> */
    public function requiredScopes(): array
    {
        return $this->destructive ? [...$this->scopes, ApiScopes::DELETE] : $this->scopes;
    }
}
