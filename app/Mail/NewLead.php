<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "New message from your site" for the site owner (design/notes/LEADS.md). Reply-To is the
 * visitor, so answering the email answers them. Plain values only: it is sent after the response,
 * outside the site's tenant context.
 */
class NewLead extends Mailable
{
    use Queueable;

    /** @param array<string, string> $fields */
    public function __construct(
        public readonly string $siteName,
        public readonly string $kind,
        public readonly string $formTitle,
        public readonly string $name,
        public readonly string $email,
        public readonly string $phone,
        public readonly string $message,
        public readonly array $fields,
        public readonly string $sourceUrl,
        public readonly ?string $inboxUrl,
        public readonly bool $hasPhoto = false,
        public readonly ?string $photoPath = null,
    ) {}

    public function envelope(): Envelope
    {
        $what = match ($this->kind) {
            'signup' => 'New sign-up',
            'enquiry' => 'New enquiry',
            'form' => 'New form answers',
            default => 'New message',
        };
        $from = $this->name !== '' ? $this->name : ($this->email !== '' ? $this->email : $this->phone);

        return new Envelope(
            subject: mb_substr($what.' on '.$this->siteName.($from !== '' ? ' from '.$from : ''), 0, 150),
            replyTo: $this->email !== '' ? [new Address($this->email, $this->name !== '' ? $this->name : null)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.new-lead', with: ['md' => self::plain(...)]);
    }

    /** The picture itself, when the message is only emailed and not kept. @return list<Attachment> */
    public function attachments(): array
    {
        return $this->photoPath !== null ? [Attachment::fromPath($this->photoPath)->as('photo.'.pathinfo($this->photoPath, PATHINFO_EXTENSION))] : [];
    }

    /**
     * A visitor's text as plain words in the Markdown email: Markdown signs are escaped so a name
     * like "[click](https://…)" stays text. Blade's {{ }} still escapes the HTML afterwards.
     */
    public static function plain(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return (string) preg_replace('/([\\\\`*_\[\]()#!|<>~{}+\-.])/', '\\\\$1', $value);
    }
}
