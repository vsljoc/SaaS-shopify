<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "Reset your password" for a platform account. Never queued: the link would stay readable in the jobs table. */
class AccountPasswordReset extends Mailable
{
    public function __construct(public readonly string $name, public readonly string $url, public readonly int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reset your '.config('platform.name').' password');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.account-password-reset');
    }
}
