<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "New order" for the store's owner. Reply-To is the shopper. Plain values only: it is sent after the response,
 * outside the store's tenant context.
 */
class NewOrder extends Mailable
{
    /**
     * @param  list<array{name: string, quantity: int, total: string}>  $items
     * @param  array<string, string>  $money  label => amount, the total last
     * @param  list<string>  $shipTo
     */
    public function __construct(
        public readonly string $storeName,
        public readonly string $number,
        public readonly string $total,
        public readonly string $payment,
        public readonly bool $cancelled,
        public readonly array $items,
        public readonly array $money,
        public readonly array $shipTo,
        public readonly string $notes,
        public readonly string $buyer,
        public readonly string $buyerEmail,
        public readonly ?string $orderUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: mb_substr(($this->cancelled ? 'Paid after it was cancelled: order ' : 'New order ').$this->number.' at '.$this->storeName.' · '.$this->total, 0, 150),
            replyTo: $this->buyerEmail !== '' ? [new Address($this->buyerEmail, $this->buyer !== '' ? $this->buyer : null)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.new-order', with: ['md' => NewLead::plain(...)]);
    }
}
