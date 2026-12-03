<?php

namespace App\Api\Tokens;

use App\Api\ApiScopes;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\User;
use App\Notifications\ApiTokenCreatedNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use League\OAuth2\Server\Exception\OAuthServerException;

/**
 * The one place that mints, lists and revokes personal API tokens. Only a family admin who can sign in may use it
 * (owner decision 2026-12-03). The plaintext token is returned once and never stored, logged, audited or mailed.
 */
final class ApiTokenService
{
    public const NAME_MAX = 60;

    public function __construct(private readonly AuditLogger $audit) {}

    /** Admin path: validates, mints for the admin, audits and e-mails the admin. */
    public function create(User $actor, string $name, array $scopes, Lifetime $lifetime): IssuedToken
    {
        $this->authorize($actor);
        $name = trim($name);
        $scopes = $this->validated($name, $scopes);

        $issued = DB::transaction(function () use ($actor, $name, $scopes, $lifetime) {
            $issued = $this->issue($actor, $name, $scopes, $lifetime, $actor);
            $this->audit->record(AuditEvent::ApiTokenCreated, $actor, [
                'grant' => $issued->grant->getKey(),
                'holder' => $actor->getKey(),
                'lifetime' => $lifetime->value,
                'scopes' => count($scopes),
                'sensitive' => array_intersect($scopes, ApiScopes::sensitive()) !== [] ? '1' : '0',
            ]);

            return $issued;
        });

        // The mail carries the name, scopes and lifetime only, never the token. Sent after the commit.
        $actor->notify(new ApiTokenCreatedNotification($name, $scopes, $lifetime->value));

        return $issued;
    }

    /**
     * Mints a token and writes its grant row. Never call this from HTTP code: it performs no authorisation.
     * Used by create() and by tests (ApiActor). The static personal TTL is reset in finally so it cannot leak.
     *
     * @param  list<string>  $scopes
     */
    public function issue(User $holder, string $name, array $scopes, Lifetime $lifetime, ?User $createdBy = null): IssuedToken
    {
        $scopes = array_values($scopes);
        $now = CarbonImmutable::now();

        Passport::personalAccessTokensExpireIn($lifetime->interval());
        try {
            $result = $holder->createToken($name, $scopes);
        } catch (OAuthServerException) {
            throw ValidationException::withMessages(['scopes' => 'api.tokens.error.scopes_invalid']);
        } finally {
            Passport::personalAccessTokensExpireIn(CarbonInterval::days((int) config('api.personal_default_days')));
        }

        $stored = array_values((array) $result->token->scopes);
        if (array_diff($scopes, $stored) !== [] || array_diff($stored, $scopes) !== []) {
            // Inside create()'s transaction this rolls the Passport row back; a bare issue() call removes it here.
            Token::query()->whereKey($result->token->getKey())->delete();
            throw new \RuntimeException('The stored token scopes differ from the requested scopes.');
        }

        $grant = (new ApiGrant)->forceFill([
            'user_id' => $holder->getKey(),
            'created_by_id' => ($createdBy ?? $holder)->getKey(),
            'token_id' => $result->token->getKey(),
            'kind' => 'personal',
            'name' => $name,
            'scopes' => $scopes,
            'lifetime' => $lifetime,
            'expires_at' => $lifetime->expiresAt($now),
        ]);
        $grant->save();

        return new IssuedToken($result->accessToken, $grant);
    }

    public function revoke(User $actor, ApiGrant $grant): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $grant) {
            $this->revokeRow($actor, $grant);
            $this->audit->record(AuditEvent::ApiTokenRevoked, $actor, [
                'grant' => $grant->getKey(),
                'holder' => $grant->user_id,
            ]);
        });
    }

    /** @return int how many tokens were revoked */
    public function revokeAll(User $actor): int
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor) {
            $grants = ApiGrant::query()->whereNull('revoked_at')->lockForUpdate()->get();
            foreach ($grants as $grant) {
                $this->revokeRow($actor, $grant);
            }
            $this->audit->record(AuditEvent::ApiTokensRevokedAll, $actor, ['count' => $grants->count()]);

            return $grants->count();
        });
    }

    /**
     * Family-wide list: active first, then tokens revoked within the last 30 days; newest first in each part.
     *
     * @return Collection<int, ApiGrant>
     */
    public function list(User $actor): Collection
    {
        $this->authorize($actor);

        return ApiGrant::query()
            ->with(['holder:id,name', 'createdBy:id,name'])
            ->where(fn ($q) => $q->whereNull('revoked_at')->orWhere('revoked_at', '>=', now()->subDays(30)))
            ->orderByRaw('revoked_at is not null')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function findGrant(int $id): ?ApiGrant
    {
        return ApiGrant::query()->find($id);
    }

    /** The grant of a Passport token id while it is neither revoked nor past our own expires_at. */
    public function activeGrantFor(string $tokenId): ?ApiGrant
    {
        $grant = ApiGrant::query()->where('token_id', $tokenId)->first();

        return $grant !== null && $grant->isActive() ? $grant : null;
    }

    public function touchLastUsed(ApiGrant $grant): void
    {
        if ($grant->last_used_at !== null && $grant->last_used_at->gt(now()->subSeconds(60))) {
            return;
        }
        ApiGrant::query()->whereKey($grant->getKey())->update(['last_used_at' => now()]);
        $grant->last_used_at = now();
    }

    private function revokeRow(User $actor, ApiGrant $grant): void
    {
        Token::query()->whereKey($grant->token_id)->update(['revoked' => true]);
        $grant->forceFill(['revoked_at' => now(), 'revoked_by_id' => $actor->getKey()])->save();
    }

    private function authorize(User $actor): void
    {
        if (! $actor->is_admin || ! $actor->canSignIn()) {
            throw new AuthorizationException;
        }
    }

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    private function validated(string $name, array $scopes): array
    {
        $errors = [];
        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'api.tokens.error.name';
        }
        $scopes = array_values(array_unique(array_map('strval', $scopes)));
        if ($scopes === [] || array_filter($scopes, fn ($s) => ! ApiScopes::isKnown($s)) !== []) {
            $errors['scopes'] = 'api.tokens.error.scopes_invalid';
        } elseif (in_array(ApiScopes::DELETE, $scopes, true)
            && array_filter($scopes, fn ($s) => str_ends_with($s, ':write')) === []) {
            $errors['scopes'] = 'api.tokens.error.delete_needs_write';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $scopes;
    }
}
