<?php

namespace App\Api;

use App\Access\Module;
use App\Models\ApiIdempotencyKey;
use Illuminate\Support\Facades\DB;

/**
 * Idempotency keys for write capabilities. Required over MCP for destructive and finance writes, optional elsewhere
 * and on REST. A result is stored per (grant, capability, key) for 24 hours; the same key with the same request
 * replays it, with a different request it is refused. Uploads never use the store (the hash would not cover the bytes).
 */
class Idempotency
{
    public const PATTERN = '/^[A-Za-z0-9._:-]{8,80}$/';

    public const DESCRIPTION = 'A unique value you choose for this action, for example a UUID. Send the same value when you retry the same action.';

    public static function required(Capability $cap, ApiContext $ctx): bool
    {
        return $ctx->via === 'mcp' && self::requiredForMcp($cap);
    }

    public static function requiredForMcp(Capability $cap): bool
    {
        return self::accepted($cap) && ($cap->destructive || ($cap->module === Module::Finance && ! $cap->readOnly));
    }

    /** Whether a key means anything for this capability: writes without file input. */
    public static function accepted(Capability $cap): bool
    {
        return ! $cap->readOnly && $cap->responseType !== 'file' && ! self::hasFileInput($cap->rules);
    }

    /** @param  array<string, mixed>  $rules */
    public static function hasFileInput(array $rules): bool
    {
        foreach ($rules as $key => $rule) {
            if (array_intersect(explode('.', strtolower((string) $key)), ['file', 'files', 'image', 'images']) !== []) {
                return true;
            }
            foreach ((array) $rule as $part) {
                if (is_string($part)) {
                    foreach (explode('|', $part) as $token) {
                        $name = strtolower(explode(':', $token, 2)[0]);
                        if (in_array($name, ['file', 'image', 'mimes', 'mimetypes', 'extensions'], true)) {
                            return true;
                        }
                    }
                } elseif (is_object($part) && preg_match('/file|image/i', class_basename($part)) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function validFormat(mixed $key): bool
    {
        return is_string($key) && preg_match(self::PATTERN, $key) === 1;
    }

    /** @param  array<string, mixed>  $merged  validated input plus typed params */
    public function hash(Capability $cap, array $merged): string
    {
        return hash('sha256', $cap->name."\n".json_encode(self::canonical($merged), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::canonical(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * Claims the key, or reports what exists.
     *
     * @return array{state: 'claimed'|'conflict'|'in_progress'|'replay', id?: int, status?: int, body?: array<string, mixed>}
     */
    public function claim(ApiContext $ctx, Capability $cap, string $key, string $hash): array
    {
        return DB::transaction(function () use ($ctx, $cap, $key, $hash) {
            $where = ['api_grant_id' => $ctx->grant->getKey(), 'capability' => $cap->name, 'key' => $key];
            // Expired rows are pruned daily; one past its 24 hours must not replay or block.
            ApiIdempotencyKey::query()->where($where)->where('created_at', '<', now()->subHours(24))->delete();

            $inserted = DB::table('api_idempotency_keys')->insertOrIgnore([...$where, 'request_hash' => $hash, 'created_at' => now()]);
            $row = ApiIdempotencyKey::query()->where($where)->lockForUpdate()->firstOrFail();

            if ($inserted === 1) {
                return ['state' => 'claimed', 'id' => (int) $row->getKey()];
            }
            if (! hash_equals((string) $row->request_hash, $hash)) {
                return ['state' => 'conflict'];
            }
            if ($row->status === null) {
                return ['state' => 'in_progress'];
            }

            return ['state' => 'replay', 'status' => (int) $row->status, 'body' => (array) json_decode((string) $row->response, true)];
        });
    }

    /** @param  array<string, mixed>  $body */
    public function complete(int $id, int $status, array $body): void
    {
        $row = ApiIdempotencyKey::query()->findOrFail($id);
        $row->status = $status;
        $row->response = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $row->save();
    }

    /** Drops a claim that never completed, so a retry may run again. */
    public function release(int $id): void
    {
        ApiIdempotencyKey::query()->whereKey($id)->whereNull('status')->delete();
    }
}
