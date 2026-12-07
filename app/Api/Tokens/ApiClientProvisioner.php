<?php

namespace App\Api\Tokens;

use Laravel\Passport\ClientRepository;
use RuntimeException;

/** Finds or creates the one personal access client that signs every API token of the users provider. */
final class ApiClientProvisioner
{
    public const NAME = 'FamilyHub personal access';

    public const PROVIDER = 'users';

    public function __construct(private readonly ClientRepository $clients) {}

    /** Idempotent; returns the client id (never the secret). */
    public function ensure(): string
    {
        try {
            return (string) $this->clients->personalAccessClient(self::PROVIDER)->getKey();
        } catch (RuntimeException) {
            return (string) $this->clients->createPersonalAccessGrantClient(self::NAME, self::PROVIDER)->getKey();
        }
    }
}
