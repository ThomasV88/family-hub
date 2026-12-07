<?php

namespace App\Api;

use App\Models\User;

/** Runs one capability for an already authorised user. Input is validated input merged with typed route params. */
interface CapabilityHandler
{
    /** @param array<string, mixed> $input @return array<string, mixed>|ApiFile */
    public function handle(User $user, array $input): array|ApiFile;
}
