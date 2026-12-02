<?php

namespace App\Medical\Ai;

use App\Medical\Ai\Agents\AgentRegistry;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/** Asks every agent for its login state and records the enum; never stores text. */
class CheckLoginJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $tries = 1;

    public function __construct()
    {
        $this->onConnection('database');
        $this->onQueue((string) config('ai.control_queue'));
    }

    public function handle(AgentRegistry $registry, AgentHealth $health, ExpiryNotifier $notifier): void
    {
        foreach ($registry->all() as $agent) {
            $state = $agent->loginStatus();
            if ($state === LoginState::LoggedIn && $health->authFailedSince($agent->key(), $this->credentialsChangedAt($agent->key()))) {
                $state = LoginState::LoggedOut;
            }
            $health->recordCheck($agent->key(), $state);
            $notifier->check($agent->key());
        }
    }

    private function credentialsChangedAt(string $agent): ?Carbon
    {
        if ($agent !== 'codex') {
            return null;
        }
        $file = rtrim((string) config('ai.codex.home'), '/').'/auth.json';
        $time = is_file($file) ? @filemtime($file) : false;

        return $time === false ? null : Carbon::createFromTimestamp($time);
    }
}
