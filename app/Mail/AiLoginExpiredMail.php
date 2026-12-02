<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

/**
 * Content-free admin alert: an AI agent's sign-in expired. Carries a prebuilt subject and plain-text body. It is queued
 * on the default queue so the ai-worker (which has no MAIL configuration) never sends mail itself; the core worker does.
 * It must not be put on the ai-control queue.
 */
class AiLoginExpiredMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $mailSubject, public readonly string $mailBody)
    {
        $this->text(new HtmlString($mailBody));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }
}
