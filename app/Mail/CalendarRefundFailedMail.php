<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** A refund that kept failing: the owner needs to refund it by hand. */
class CalendarRefundFailedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $amount, public readonly string $title, public readonly string $link) {}

    public function build(): self
    {
        return $this->subject('A booking refund needs your attention')->view('emails.calendar-refund-failed');
    }
}
