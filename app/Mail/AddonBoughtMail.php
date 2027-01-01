<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

/** To the platform owner: someone paid for a service that is done by hand. */
class AddonBoughtMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $services */
    public function __construct(
        public readonly array $services, public readonly string $workspace, public readonly string $buyer, public readonly string $link,
    ) {}

    public function build(): self
    {
        return $this->subject('To do: '.implode(', ', $this->services).' for '.$this->workspace)->view('emails.addon-bought');
    }
}
