<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "Reset your password" for a shopper of one store, with the store's name. */
class StorefrontPasswordReset extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $storeName,
        public readonly string $customerName,
        public readonly string $url,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reset your '.$this->storeName.' password');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.storefront-password-reset');
    }
}
