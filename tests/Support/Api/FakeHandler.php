<?php

namespace Tests\Support\Api;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\AuditEntry;
use App\Models\User;

/** Records that it ran and how many api_call rows existed at that moment (the audit row must come first). */
class FakeHandler implements CapabilityHandler
{
    public static int $runs = 0;

    public static ?int $auditRowsWhenRun = null;

    public static function reset(): void
    {
        self::$runs = 0;
        self::$auditRowsWhenRun = null;
    }

    public function handle(User $user, array $input): array|ApiFile
    {
        self::$runs++;
        self::$auditRowsWhenRun = AuditEntry::where('event', 'api_call')->count();

        return ['ok' => true, 'input' => $input];
    }
}
