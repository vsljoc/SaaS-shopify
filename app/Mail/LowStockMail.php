<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** The morning email about products that ran low or sold out since the last one (App\Services\Inventory\LowStock). */
class LowStockMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param list<array{name: string, sku: string, left: int, url: string, order: ?int, coming: int}> $rows */
    public function __construct(public string $name, public string $business, public array $rows, public int $count, public int $still, public string $link) {}

    public function envelope(): Envelope
    {
        $out = count(array_filter($this->rows, static fn (array $row): bool => $row['left'] === 0));

        return new Envelope(subject: $this->business.': '.($out === $this->count ? $out.' '.Str::plural('product', $out).' sold out'
            : $this->count.' '.Str::plural('product', $this->count).' '.($this->count === 1 ? 'is' : 'are').' running low'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.low-stock');
    }
}
