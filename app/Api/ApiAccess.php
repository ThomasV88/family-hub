<?php

namespace App\Api;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\User;
use App\Security\AppSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** The admin kill switch. Read from AppSettings per request (bind scoped), changed only by an admin who can sign in. */
class ApiAccess
{
    public const SETTING = 'api_access';

    public function __construct(private readonly AppSettings $settings, private readonly AuditLogger $audit) {}

    public function mode(): ApiAccessMode
    {
        return ApiAccessMode::tryFrom((string) $this->settings->get(self::SETTING, 'on')) ?? ApiAccessMode::On;
    }

    public function set(User $actor, ApiAccessMode $mode): void
    {
        if (! $actor->is_admin || ! $actor->canSignIn()) {
            throw new AuthorizationException;
        }
        $from = $this->mode();
        if ($from === $mode) {
            return;
        }

        DB::transaction(function () use ($actor, $from, $mode) {
            $this->settings->set(self::SETTING, $mode->value);
            $this->audit->record(AuditEvent::ApiAccessChanged, $actor, ['from' => $from->value, 'to' => $mode->value]);
        });
    }
}
