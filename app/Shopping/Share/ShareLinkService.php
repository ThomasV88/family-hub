<?php

namespace App\Shopping\Share;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ShoppingList;
use App\Models\ShoppingShareLink;
use App\Models\User;
use App\Shopping\ListStatus;
use App\Shopping\Queries\ListQuery;
use App\Shopping\ShoppingAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner side of the public shopping links. The token is 256 random bits; only its SHA-256 hash is stored, so the full URL
 * exists once, in the response to the person who created it. Nothing here logs, audits or stores the token or the name.
 */
final class ShareLinkService
{
    public function __construct(private readonly ShoppingAccess $access, private readonly AuditLogger $audit) {}

    /** 32 random bytes as base64url without padding: 43 characters. */
    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function url(string $token): string
    {
        return url('/s/'.$token);
    }

    /** @return array{link: ShoppingShareLink, token: string} */
    public function create(User $actor, int $listId, string $name): array
    {
        return DB::transaction(function () use ($actor, $listId, $name) {
            $list = ListQuery::lockForActor($actor, $listId, $this->access);
            abort_unless($this->access->mayManage($actor, $list), 403);
            abort_if($list->status === ListStatus::Done, 409);

            $name = $this->cleanName($name)
                ?? throw ValidationException::withMessages(['name' => 'shopping.error.share_name_invalid']);

            $active = ShoppingShareLink::query()->where('list_id', $list->id)->whereNull('revoked_at')->count();
            if ($active >= (int) config('shopping.share.max_active')) {
                throw ValidationException::withMessages(['name' => 'shopping.error.share_limit']);
            }

            $token = self::newToken();
            $link = new ShoppingShareLink;
            $link->forceFill([
                'list_id' => $list->id,
                'token_hash' => self::hashToken($token),
                'name' => $name,
                'created_by' => $actor->id,
            ])->save();

            $this->audit->record(AuditEvent::ShoppingShareCreated, $actor, ['list' => $list->id, 'link' => $link->id]);

            return ['link' => $link, 'token' => $token];
        });
    }

    public function revoke(User $actor, int $listId, int $linkId): void
    {
        DB::transaction(function () use ($actor, $listId, $linkId) {
            $list = ListQuery::lockForActor($actor, $listId, $this->access);
            abort_unless($this->access->mayManage($actor, $list), 403);

            $link = ShoppingShareLink::query()->where('list_id', $list->id)->whereKey($linkId)->lockForUpdate()->firstOrFail();
            if ($link->revoked_at !== null) {
                return;
            }
            $link->forceFill(['revoked_at' => now()])->save();

            $this->audit->record(AuditEvent::ShoppingShareRevoked, $actor, ['list' => $list->id, 'link' => $link->id]);
        });
    }

    /** Null for an unknown token, a revoked link or a list that no longer exists. */
    public function findActiveByToken(string $plain): ?ShoppingShareLink
    {
        $link = ShoppingShareLink::query()->where('token_hash', self::hashToken($plain))->whereNull('revoked_at')->first();
        if ($link === null || ! ShoppingList::query()->whereKey($link->list_id)->exists()) {
            return null;
        }

        return $link;
    }

    /** Records the use, at most once per configured interval so a polling page does not write on every tick. */
    public function touch(ShoppingShareLink $link): void
    {
        $every = (int) config('shopping.share.last_used_resolution_seconds');
        if ($link->last_used_at === null || $link->last_used_at->lte(now()->subSeconds($every))) {
            $link->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }

    private function cleanName(string $name): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '') {
            return null;
        }

        return mb_substr($name, 0, (int) config('shopping.share.name_max'));
    }
}
