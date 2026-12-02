<?php

namespace App\Medical\Ai;

use App\Mail\AiLoginExpiredMail;
use App\Medical\Queries\AiAgentSettingsQuery;
use App\Models\AiAgentStatus;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mails the administrators once per login expiry episode of an AI agent (issue #34). An episode starts when the agent
 * reads as expired and ends only when it reads as logged in again; "not responding" and "unknown" neither mail nor reset,
 * so a flapping check cannot cause a second mail. The first check to claim the marker (atomic conditional update) sends.
 * An agent that is switched off in the settings never mails. Called only from the worker jobs, never from a web request. Mail is queued (the ai-worker has no MAIL config).
 * Nothing the CLI printed is used: the text is prebuilt lang text with a label and a generic command.
 */
final class ExpiryNotifier
{
    private const AGENTS = [
        'codex' => ['label' => 'Codex', 'command' => 'docker compose exec ai-worker codex login --device-auth'],
        'copilot' => ['label' => 'GitHub Copilot', 'command' => 'docker compose exec ai-worker copilot login --device-code'],
    ];

    public function __construct(private readonly AgentHealth $health, private readonly AiAgentSettingsQuery $settings) {}

    public function check(string $agent): void
    {
        if (! isset(self::AGENTS[$agent])) {
            return;
        }
        $state = $this->health->display($agent);

        if ($state === 'logged_in') {
            AiAgentStatus::query()->toBase()->where('agent', $agent)->whereNotNull('expiry_notified_at')
                ->update(['expiry_notified_at' => null, 'updated_at' => now()]);

            return;
        }
        // A switched-off agent is not in use, so its expired login is no alert.
        if ($state !== 'expired' || ! in_array($agent, $this->settings->enabledKeys(), true)) {
            return;
        }

        $claimed = AiAgentStatus::query()->toBase()->where('agent', $agent)->whereNull('expiry_notified_at')
            ->update(['expiry_notified_at' => now(), 'updated_at' => now()]);
        if ($claimed === 1) {
            $this->send($agent);
        }
    }

    private function send(string $agent): void
    {
        $meta = self::AGENTS[$agent];
        foreach (User::query()->where('is_admin', true)->orderBy('id')->get() as $user) {
            if (! $user->canSignIn()) {
                continue;
            }
            try {
                $locale = $user->preferredLocale() ?? (string) config('app.locale');
                $params = ['agent' => $meta['label'], 'command' => $meta['command']];
                Mail::to($user->email)->queue(new AiLoginExpiredMail(
                    trans('mail.ai_expired_subject', $params, $locale),
                    trans('mail.ai_expired_body', $params, $locale),
                ));
            } catch (Throwable) {
                // One failed queue push must not stop the others or the job; no message is logged.
            }
        }
    }
}
