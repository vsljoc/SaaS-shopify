<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** Sent once when a webhook address keeps failing and is switched off. */
class CalendarWebhookDisabledMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url, public readonly string $error, public readonly string $link) {}

    public function build(): self
    {
        return $this->subject('A booking webhook was switched off')->view('emails.calendar-webhook-disabled');
    }
}
