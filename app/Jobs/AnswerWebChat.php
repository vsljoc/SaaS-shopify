<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Ai\ChatPlayground;
use App\Services\Ai\WebChats;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** The AI's reply to a website chat message. Never retried: a lost reply becomes a handover instead. */
class AnswerWebChat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $messageId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('web-chat-message-'.$this->messageId))->dontRelease()->expireAfter(180)];
    }

    public function handle(WebChats $chats, ChatPlayground $engine): void
    {
        $chats->answer($this->messageId, $engine);
    }

    public function failed(?\Throwable $error): void
    {
        app(WebChats::class)->stopTyping($this->messageId);
    }
}
