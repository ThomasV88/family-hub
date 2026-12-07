<?php

namespace App\Api;

use App\Models\ApiGrant;
use LogicException;

/**
 * The authenticated API call: which grant, which token and which scopes. Built by the transport middleware
 * (17-07) with ApiContext::bind(); effective scopes are the token's scopes AND the grant's scopes.
 */
final class ApiContext
{
    /** @param  list<string>  $scopes */
    public function __construct(
        public readonly ApiGrant $grant,
        public readonly string $tokenId,
        public readonly array $scopes,
        public readonly string $client = 'personal',
        public readonly string $via = 'rest',
    ) {}

    /** The same call arriving through another transport (rest|mcp): only the audit `via` differs. */
    public function withVia(string $via): self
    {
        return new self($this->grant, $this->tokenId, $this->scopes, $this->client, $via);
    }

    /**
     * @param  list<string>  $tokenScopes  scopes carried by the token itself
     */
    public static function for(ApiGrant $grant, string $tokenId, array $tokenScopes, string $client = 'personal'): self
    {
        $stored = (array) $grant->scopes;

        return new self($grant, $tokenId, array_values(array_intersect($tokenScopes, $stored)), $client);
    }

    /** Makes this the context of the current request. */
    public static function bind(self $context): void
    {
        app()->instance(self::class, $context);
    }

    public static function unbound(): never
    {
        throw new LogicException('ApiContext is only available inside an authenticated API request.');
    }

    public function has(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
