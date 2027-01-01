<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "You left something in your cart", to a shopper who wants emails from the store. Plain values only. */
class CartReminder extends Mailable
{
    /** @param list<array{name: string, quantity: int, total: string}> $items */
    public function __construct(
        public readonly string $storeName,
        public readonly string $customerName,
        public readonly array $items,
        public readonly ?string $coupon,
        public readonly string $cartUrl,
        public readonly string $settingsUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: mb_substr('Your cart at '.$this->storeName.' is still here', 0, 150));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.cart-reminder', with: ['md' => NewLead::plain(...)]);
    }
}
