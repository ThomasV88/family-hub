<?php

namespace App\Access;

use App\Api\Tokens\ApiTokenService;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of users.api_access (besides the staging seeder): whether a member may connect AI apps over OAuth.
 * Switching it off revokes the member's OAuth grants in the same transaction. No preset grants it.
 */
class ApiAccessGrantService
{
    public function __construct(private readonly AuditLogger $audit, private readonly ApiTokenService $tokens) {}

    /** @return bool whether anything changed */
    public function set(User $actor, User $member, bool $on): bool
    {
        if (! $actor->is_admin || ! $actor->canSignIn()) {
            throw new AuthorizationException;
        }
        if ($on && ! $member->canSignIn()) {
            throw ValidationException::withMessages(['api_access' => 'api.tokens.error.holder']);
        }

        return DB::transaction(function () use ($actor, $member, $on) {
            $member = User::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            if ((bool) $member->api_access === $on) {
                return false;
            }

            $member->forceFill(['api_access' => $on])->save();
            $this->audit->record(AuditEvent::MemberApiAccessChanged, $actor, [
                'member' => $member->getKey(),
                'value' => $on ? 'on' : 'off',
            ], $member);
            if (! $on) {
                $this->tokens->revokeOauthFor($member, $actor, 'api_access_off');
            }

            return true;
        });
    }
}
