<?php

namespace App\Medical\Ai;

use App\Medical\Ai\Work\WorkDir;
use App\Medical\Queries\AiAgentSettingsQuery;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Daily keep-alive of the Codex login (issue #34): one minimal real call, so the ChatGPT token is refreshed by use and a
 * revoked one is noticed within a day. One spawn per run (counted), skipped when Codex is off, cooling down or already
 * expired. Records enums and timestamps only; nothing the CLI printed is stored or logged, and no call row is written.
 */
class KeepAliveJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public int $tries = 1;

    public int $timeout;

    public function __construct()
    {
        $this->timeout = (int) config('ai.timeouts.keep_alive') + 30;
        $this->onConnection('database');
        $this->onQueue((string) config('ai.control_queue'));
    }

    public function handle(AgentHealth $health, AiAgentSettingsQuery $settings, ExpiryNotifier $notifier): void
    {
        if (! in_array('codex', $settings->enabledKeys(), true)
            || $health->coolingDown('codex')
            || $health->display('codex') === 'expired') {
            return;
        }

        $dir = null;
        try {
            $dir = WorkDir::create();
            $health->recordSpawn('codex');
            match (app(CodexRunner::class)->ping($dir->path())) {
                PingResult::Ok => $health->recordSuccess('codex'),
                PingResult::Auth => $health->recordAuthFailure('codex'),
                default => null,
            };
        } catch (Throwable) {
            // tries is 1 and the next day tries again; the message is never logged.
        } finally {
            $dir?->cleanup();
        }

        $notifier->check('codex');
    }
}
