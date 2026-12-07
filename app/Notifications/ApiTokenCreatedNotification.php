<?php

namespace App\Notifications;

use App\Api\ApiScopes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the creating admin an API token was created (for their account, or for the named member). Carries the name, scopes and lifetime, never the token. */
class ApiTokenCreatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $scopes */
    public function __construct(public string $tokenName, public array $scopes, public string $lifetime, public ?string $holderName = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = in_array($notifiable->locale ?? null, ['sk', 'pl', 'en'], true) ? $notifiable->locale : 'en';
        $scopes = implode(', ', array_filter($this->scopes, fn ($s) => ApiScopes::isKnown($s)));
        $lifetime = trans('mail.api_token_created_lifetime_'.$this->lifetime, [], $locale);

        $mail = (new MailMessage)
            ->subject(trans('mail.api_token_created_subject', [], $locale))
            ->greeting(trans('mail.invite_greeting', [], $locale))
            ->line(trans('mail.api_token_created_line', ['name' => $this->tokenName], $locale));
        if ($this->holderName !== null) {
            $mail->line(trans('mail.api_token_created_holder', ['holder' => $this->holderName], $locale));
        }

        return $mail
            ->line(trans('mail.api_token_created_scopes', ['scopes' => $scopes], $locale))
            ->line(trans('mail.api_token_created_lifetime', ['lifetime' => $lifetime], $locale))
            ->line(trans('mail.api_token_created_time', ['time' => now()->setTimezone(config('app.timezone'))->format('Y-m-d H:i')], $locale))
            ->line(trans('mail.api_token_created_action', [], $locale))
            ->salutation(trans('mail.salutation', [], $locale));
    }
}
