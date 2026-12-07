<?php

namespace App\Api;

use App\Access\Module;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Consent and notice acknowledgements through a token are SENSITIVE: an agent acting on untrusted content could
 * acknowledge them for its holder. Each one leaves a dedicated api_consent_recorded row (holder as actor, grant,
 * creator, kind, person, value) written in the SAME transaction and BEFORE the change. If the audit write fails
 * nothing is stored; if the action reports that it stored nothing the row is rolled back with it.
 */
class ConsentAudit
{
    public const KINDS = ['recipes_ai_notice', 'health_ai_consent', 'health_ai_notice', 'health_ocr_notice'];

    public const VALUES = ['on', 'off', 'ack'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  callable(): mixed  $action  returns false when it refused or stored nothing
     * @return mixed what the action returned; false after a refusal (audit row rolled back)
     */
    public function within(User $holder, string $kind, ?string $subject, string $value, callable $action): mixed
    {
        if (! in_array($kind, self::KINDS, true) || ! in_array($value, self::VALUES, true)) {
            throw new InvalidArgumentException('Unknown consent kind or value.');
        }
        $ctx = app()->bound(ApiContext::class) ? app(ApiContext::class) : ApiContext::unbound();
        $module = str_starts_with($kind, 'health_') ? Module::Health : Module::Recipes;
        $meta = [
            'via' => $ctx->via,
            'token' => $ctx->grant->getKey(),
            ...($ctx->grant->created_by_id !== null ? ['creator' => $ctx->grant->created_by_id] : []),
            'kind' => $kind,
            ...($subject !== null ? ['subject' => $subject] : []),
            'value' => $value,
        ];

        try {
            return DB::transaction(function () use ($holder, $meta, $module, $action): mixed {
                $this->audit->record(AuditEvent::ApiConsentRecorded, $holder, $meta, null, $module);
                $result = $action();
                if ($result === false) {
                    throw new ConsentNotStored;
                }

                return $result;
            });
        } catch (ConsentNotStored) {
            return false;
        }
    }
}
