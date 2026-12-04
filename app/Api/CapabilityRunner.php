<?php

namespace App\Api;

use App\Access\AccessGate;
use App\Access\Module;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The one place a capability runs. Fixed order, every refusal has a stable code and leaves an audit row:
 * kill switch for sensitive modules, token scopes (plus delete when destructive), live AccessGate level
 * (primary and secondary modules), validation, audit row, handler. The audit write is NOT wrapped in a
 * try/catch: when it fails the exception propagates and the handler never runs (fail closed, API-03).
 */
class CapabilityRunner
{
    public function __construct(
        private readonly AccessGate $gate,
        private readonly AuditLogger $audit,
        private readonly ApiAccess $access,
        private readonly Idempotency $idempotency,
    ) {}

    /**
     * @param  array<string, mixed>  $input  body/query input
     * @param  array<string, mixed>  $params  route params (typed here)
     * @param  mixed  $idempotencyKey  the Idempotency-Key header (REST) or idempotency_key argument (MCP), not a capability rule
     * @return array{status: int, body: array<string, mixed>, headers: array<string, string>, file: ?ApiFile}
     */
    public function run(Capability $cap, User $user, ApiContext $ctx, array $input, array $params, mixed $idempotencyKey = null): array
    {
        $locale = $user->preferredLocale();
        $ids = AuditIds::from($cap, $params);

        // 1. Kill switch for the sensitive modules (the whole-API switch is enforced by the transport).
        if (! $this->access->mode()->allowsModule($cap->module)) {
            $this->auditCall($cap, $user, $ctx, 'denied_sensitive', $ids);

            return $this->refuse(new ApiDenied('api_sensitive_disabled'), $locale);
        }

        // 2. Token scopes, and the delete grant for destructive capabilities.
        $required = $cap->requiredScopes();
        if (array_diff($required, $ctx->scopes) !== []) {
            $this->auditCall($cap, $user, $ctx, 'denied_scope', $ids);

            return $this->refuse(ApiDenied::insufficientScope($required), $locale);
        }

        // 3. The live level, read from the gate on every run: the effective right is scope AND level.
        if (! $this->levelAllows($cap, $user)) {
            $this->auditCall($cap, $user, $ctx, 'denied_level', $ids);

            return $this->refuse(new ApiDenied('forbidden'), $locale);
        }

        // 4. Validation, then the typed route params.
        $typed = $this->typedParams($cap, $params);
        $validator = Validator::make($input, $cap->rules);
        if ($typed === null || $validator->fails()) {
            $this->auditCall($cap, $user, $ctx, 'invalid', $ids);

            return $this->refuse(
                $typed === null ? new ApiDenied('not_found') : new ApiDenied('validation_failed', [], $this->failureKeys($validator->failed())),
                $locale,
            );
        }
        $merged = [...$validator->validated(), ...$typed];

        // 5. Idempotency key: required over MCP for destructive and finance writes, optional otherwise. Ignored for reads and uploads.
        $claimId = null;
        $key = Idempotency::accepted($cap) ? $idempotencyKey : null;
        $required = Idempotency::required($cap, $ctx);
        if (($required && $key === null) || ($key !== null && ! Idempotency::validFormat($key))) {
            $this->auditCall($cap, $user, $ctx, 'invalid', $ids);

            return $this->refuse(new ApiDenied('validation_failed', [], [$key === null ? 'idempotency_key.required' : 'idempotency_key.format']), $locale);
        }

        // 6. Audit BEFORE the handler. No try/catch around the audit on purpose: a failed write stops the call. Only the
        // claim is released on the way out, so a retry is never stuck behind "in progress".
        try {
            if ($key !== null) {
                $claim = $this->idempotency->claim($ctx, $cap, $key, $this->idempotency->hash($cap, $merged));
                if ($claim['state'] !== 'claimed') {
                    return $this->idempotentOutcome($cap, $user, $ctx, $claim, $merged, $locale);
                }
                $claimId = $claim['id'];
            }
            $this->auditCall($cap, $user, $ctx, 'allowed', AuditIds::from($cap, $merged));
        } catch (Throwable $e) {
            if ($claimId !== null) {
                $this->idempotency->release($claimId);
            }

            throw $e;
        }

        // 7. The handler.
        try {
            $result = app($cap->handler)->handle($user, $merged);
        } catch (Throwable $e) {
            if ($claimId !== null) {
                $this->idempotency->release($claimId);
            }

            return $this->refuse($this->mapped($e), $locale);
        }

        if ($claimId !== null && ! ($result instanceof ApiFile)) {
            try {
                $this->idempotency->complete($claimId, $cap->successStatus, $result);
            } catch (Throwable $e) {
                // The handler ran. The claim stays (a retry then gets "in progress" instead of running twice).
                report($e);
            }
        }

        if ($result instanceof ApiFile) {
            return ['status' => $cap->successStatus, 'body' => [], 'headers' => [], 'file' => $result];
        }

        return ['status' => $cap->successStatus, 'body' => $result, 'headers' => [], 'file' => null];
    }

    /**
     * @param  array{state: string, status?: int, body?: array<string, mixed>}  $claim
     * @param  array<string, mixed>  $merged
     * @return array{status: int, body: array<string, mixed>, headers: array<string, string>, file: null}
     */
    private function idempotentOutcome(Capability $cap, User $user, ApiContext $ctx, array $claim, array $merged, ?string $locale): array
    {
        if ($claim['state'] === 'replay') {
            $this->auditCall($cap, $user, $ctx, 'replayed', AuditIds::from($cap, $merged));

            return ['status' => $claim['status'], 'body' => $claim['body'], 'headers' => [], 'file' => null];
        }

        $this->auditCall($cap, $user, $ctx, 'invalid', AuditIds::from($cap, $merged));

        return $this->refuse(
            $claim['state'] === 'conflict' ? new ApiDenied('idempotency_conflict') : new ApiDenied('idempotency_in_progress', ['Retry-After' => '2']),
            $locale,
        );
    }

    private function levelAllows(Capability $cap, User $user): bool
    {
        if ($cap->module !== null && ! $this->gate->allows($user, $cap->module, $cap->level)) {
            return false;
        }
        foreach ($cap->secondaryModules as $module => $level) {
            if (! $this->gate->allows($user, Module::from($module), $level)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, int|string>|null null when a param does not have its declared type
     */
    private function typedParams(Capability $cap, array $params): ?array
    {
        $typed = [];
        foreach ($cap->params as $name => $type) {
            $value = $params[$name] ?? null;
            if ($type === 'int' && (is_int($value) || (is_string($value) && ctype_digit($value)))) {
                $typed[$name] = (int) $value;
            } elseif ($type === 'uuid' && is_string($value) && Str::isUuid($value)) {
                $typed[$name] = strtolower($value);
            } else {
                return null;
            }
        }

        return $typed;
    }

    /**
     * Field and rule names only (for example "title.required"): the rules come from the capability, never from the input.
     *
     * @param  array<string, array<string, mixed>>  $failed
     * @return list<string>
     */
    private function failureKeys(array $failed): array
    {
        $keys = [];
        foreach ($failed as $field => $rules) {
            foreach (array_keys($rules) as $rule) {
                $keys[] = $field.'.'.Str::snake((string) $rule);
            }
        }

        return $keys;
    }

    /** @param  array<string, string|int>  $ids */
    private function auditCall(Capability $cap, User $user, ApiContext $ctx, string $outcome, array $ids): void
    {
        $this->audit->record(AuditEvent::ApiCall, $user, [
            'via' => $ctx->via,
            'token' => $ctx->grant->getKey(),
            ...($ctx->grant->created_by_id !== null ? ['creator' => $ctx->grant->created_by_id] : []),
            'client' => $ctx->client,
            'capability' => $cap->name,
            'outcome' => $outcome,
            ...$ids,
        ], null, $cap->module);
    }

    private function mapped(Throwable $e): ApiDenied
    {
        if ($e instanceof ApiDenied) {
            return $e;
        }
        if ($e instanceof ModelNotFoundException) {
            return new ApiDenied('not_found');
        }
        if ($e instanceof AuthorizationException) {
            return new ApiDenied('forbidden');
        }
        if ($e instanceof ValidationException) {
            return new ApiDenied('validation_failed', [], $this->failureKeys($e->validator->failed()));
        }
        if ($e instanceof HttpExceptionInterface) {
            $code = [401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not_found', 409 => 'conflict', 422 => 'validation_failed', 423 => 'locked', 429 => 'too_many_requests'][$e->getStatusCode()] ?? null;
            if ($code !== null) {
                return new ApiDenied($code);
            }
        }

        report($e);

        return new ApiDenied('server_error');
    }

    /** @return array{status: int, body: array<string, mixed>, headers: array<string, string>, file: null} */
    private function refuse(ApiDenied $denied, ?string $locale): array
    {
        return ['status' => $denied->status(), 'body' => $denied->body($locale), 'headers' => $denied->headers, 'file' => null];
    }
}
