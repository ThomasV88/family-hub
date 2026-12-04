<?php

namespace App\Notifications;

use App\Access\Module;
use App\Api\ApiScopes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the member an assistant was connected to their account (every approval). Never carries a code, a token or the redirect path. */
class ApiConnectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $scopes */
    public function __construct(public string $clientName, public string $redirectHost, public array $scopes) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = in_array($notifiable->locale ?? null, ['sk', 'pl', 'en'], true) ? $notifiable->locale : 'en';

        $parts = [];
        foreach (Module::cases() as $module) {
            $read = in_array(ApiScopes::read($module), $this->scopes, true);
            $write = in_array(ApiScopes::write($module), $this->scopes, true);
            if ($read || $write) {
                $parts[] = ucfirst($module->value).' ('.trans($write ? 'mail.api_connected_write' : 'mail.api_connected_read', [], $locale).')';
            }
        }
        if (in_array(ApiScopes::DELETE, $this->scopes, true)) {
            $parts[] = trans('mail.api_connected_delete', [], $locale);
        }

        return (new MailMessage)
            ->subject(trans('mail.api_connected_subject', [], $locale))
            ->greeting(trans('mail.invite_greeting', [], $locale))
            ->line(trans('mail.api_connected_line', ['client' => $this->clientName], $locale))
            ->line(trans('mail.api_connected_host', ['host' => $this->redirectHost], $locale))
            ->line(trans('mail.api_connected_time', ['time' => now()->setTimezone(config('app.timezone'))->format('Y-m-d H:i')], $locale))
            ->line(trans('mail.api_connected_modules', ['modules' => implode(', ', $parts)], $locale))
            ->line(trans('mail.api_connected_action', ['url' => rtrim((string) config('app.url'), '/').'/settings/connected-apps'], $locale))
            ->salutation(trans('mail.salutation', [], $locale));
    }
}
