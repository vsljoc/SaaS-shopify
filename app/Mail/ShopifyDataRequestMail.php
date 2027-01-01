<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A buyer of a Shopify store asked what is known about them: this is what we have (App\Services\Inventory\ShopifyNotices). */
class ShopifyDataRequestMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param list<array{number: string, at: string, lines: list<string>}> $orders */
    public function __construct(public string $name, public string $shop, public string $request, public array $orders) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'A customer of '.$this->shop.' asked for their data');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.shopify-data-request');
    }
}
