<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A short email about what happened to somebody's site or account. */
final class SiteNews extends Notification
{
    /** @param list<string> $lines @param array{0: string, 1: string}|null $action */
    public function __construct(public readonly string $subject, public readonly array $lines, public readonly ?array $action = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $this->action === null ? $mail : $mail->action(...$this->action);
    }
}
