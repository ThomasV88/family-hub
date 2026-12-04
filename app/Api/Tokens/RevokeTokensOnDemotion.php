<?php

namespace App\Api\Tokens;

use App\Models\User;

/**
 * When an admin loses the admin role, every token connected to them (held or created for other members) is revoked
 * in the same transaction as the role change (not afterCommit) and audited. Owner decision 2026-12-04.
 */
class RevokeTokensOnDemotion
{
    public function updated(User $user): void
    {
        if ($user->wasChanged('is_admin') && $user->getOriginal('is_admin') && ! $user->is_admin) {
            // In the console there is no signed-in user, so the actor stays null.
            app(ApiTokenService::class)->revokeConnectedTo($user, auth()->user());
        }
    }
}
