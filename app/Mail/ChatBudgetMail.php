<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A website chatbot used 80% of its monthly AI budget, or ran out of it. */
class ChatBudgetMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $kind, public string $bot, public string $used, public string $limit, public string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->kind === 'out'
            ? $this->bot.' has used its AI budget for this month'
            : $this->bot.' has used 80% of its AI budget for this month');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.chat-budget');
    }
}
