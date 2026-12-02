<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class WorkspaceInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $workspaceName, public readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Invitation to '.$this->workspaceName)
            ->line('You have been invited to join a workspace.')
            ->action('Review invitation', route('invitations.show', ['token' => $this->token]))
            ->line('The invitation expires in seven days. Sign in with this email address and verify it first.');
    }
}
