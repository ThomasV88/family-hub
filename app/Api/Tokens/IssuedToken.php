<?php

namespace App\Api\Tokens;

use App\Models\ApiGrant;

/** The result of minting: the plaintext JWT exists only here, once. Hidden from dumps and refuses serialisation. */
final readonly class IssuedToken
{
    public function __construct(public string $plainText, public ApiGrant $grant) {}

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['grant' => $this->grant->getKey()];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        return ['grant' => $this->grant->getKey()];
    }
}
