<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** A reminder in the words of the platform owner (App\Services\Platform\DripMails). */
class DripMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $title, public readonly string $text, public readonly ?string $link, public readonly string $button) {}

    public function build(): self
    {
        return $this->subject($this->title)->view('emails.drip');
    }
}
