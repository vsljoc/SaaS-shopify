<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the team a website chat needs a person, or that a visitor wrote again in a chat a person handles. */
class WebChatAlertMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $kind, public string $deployment, public string $who, public string $preview, public string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->kind === 'person'
            ? $this->who.' would like to talk to a person'
            : 'New message from '.$this->who);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.web-chat-alert');
    }
}
