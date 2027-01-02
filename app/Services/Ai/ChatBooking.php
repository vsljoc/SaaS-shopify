<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Services\ToolSwitches;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Chat and calendar together: a "Book a time" button opens the workspace's booking page with the visitor's
 * name and email already filled in. The details go through a short-lived, single-use server record; the link
 * holds only its random id. A booking made that way is noted in the chat.
 */
final class ChatBooking
{
    use AiDatabase;

    public const LINK_MINUTES = 30;

    /** How long after opening the link a booking still counts as coming from the chat. */
    public const SESSION_MINUTES = 120;

    public const OFFER = 'You can pick a time that suits you here.';

    public const SESSION_KEY = 'chat_handoff';

    /** A visitor asking to book, in their own words. */
    public static function wantsBooking(string $text): bool
    {
        return (bool) preg_match('/\b(book|schedule|reserve|arrange|set up)\s+(a|an|the|my|some)?\s*(time|slot|call|meeting|appointment|demo|session|consultation|visit)\b|\b(make|get|need|want)\s+(an?\s+)?(appointment|booking|demo|consultation)\b|\bfree\s+(time|slots?)\b|\bwhen\s+are\s+you\s+(free|available)\b|\b(your|you\s+have)\s+availability\b/iu', $text);
    }

    // ---- Settings -----------------------------------------------------------------------------

    /** Booking pages of the workspace with their meeting types, for the chatbot editor. */
    public function options(string $workspace): Collection
    {
        return BookingPage::query()->where(['workspace_id' => $workspace, 'is_active' => true])->orderBy('title')
            ->with(['eventTypes' => fn ($q) => $q->where('is_active', true)])->get();
    }

    /** "page:12" or "type:12:34" from the editor, checked against the workspace. */
    public function parse(string $workspace, ?string $value): array
    {
        if ($value === null || $value === '') {
            return ['booking_page_id' => null, 'booking_event_type_id' => null];
        }
        if (! preg_match('/^(?:page:(\d+)|type:(\d+):(\d+))$/', $value, $m)) {
            throw ValidationException::withMessages(['booking' => 'Choose a booking page.']);
        }
        $pageId = (int) ($m[1] ?: $m[2]);
        $typeId = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null;
        $page = BookingPage::query()->where(['id' => $pageId, 'workspace_id' => $workspace])->first();
        if (! $page || ($typeId !== null && ! $page->eventTypes()->where('cal_event_types.id', $typeId)->exists())) {
            throw ValidationException::withMessages(['booking' => 'Choose one of your booking pages.']);
        }

        return ['booking_page_id' => $page->id, 'booking_event_type_id' => $typeId];
    }

    /** @return array{0: BookingPage, 1: ?EventType}|null the live booking target of a chatbot */
    public function target(object $deployment): ?array
    {
        if (empty($deployment->booking_page_id) || ! app(ToolSwitches::class)->on('calendar')) {
            return null;
        }
        $page = BookingPage::query()->where(['id' => $deployment->booking_page_id, 'workspace_id' => $deployment->workspace_id, 'is_active' => true])->first();
        if (! $page) {
            return null;
        }
        $type = null;
        if (! empty($deployment->booking_event_type_id)) {
            $type = $page->eventTypes()->where('cal_event_types.id', $deployment->booking_event_type_id)->where('cal_event_types.is_active', true)->first();
            if (! $type) {
                return null;
            }
        }

        return [$page, $type];
    }

    // ---- Chat side ----------------------------------------------------------------------------

    /** A booking button in the chat, posted by the bot or a team member. */
    public function offer(string $chatId, ?int $userId = null): void
    {
        $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chatId, 'role' => $userId ? 'agent' : 'system', 'user_id' => $userId,
            'body' => self::OFFER, 'action' => 'booking', 'created_at' => now()]);
        $this->db()->table('ai_chats')->where('id', $chatId)->update(['last_message_at' => now(), 'updated_at' => now()]);
    }

    /** A fresh single-use link for this chat's visitor. */
    public function link(object $deployment, object $chat): string
    {
        $target = $this->target($deployment);
        abort_unless($target, 404);
        [$page, $type] = $target;
        $token = Str::random(40);
        $this->db()->table('ai_chat_handoffs')->where('expires_at', '<', now()->subDay())->delete();
        $this->db()->table('ai_chat_handoffs')->insert([
            'token_hash' => hash('sha256', $token), 'chat_id' => $chat->id, 'booking_page_id' => $page->id, 'event_type_id' => $type?->id,
            'name' => $chat->visitor_name, 'email' => $chat->visitor_email, 'expires_at' => now()->addMinutes(self::LINK_MINUTES), 'created_at' => now(),
        ]);

        return $type ? \App\Services\Calendar\OwnAddress::link($page, 'book.event', ['page' => $page->slug, 'type' => $type->slug, 'handoff' => $token]) : \App\Services\Calendar\OwnAddress::link($page, 'book.page', ['page' => $page->slug, 'handoff' => $token]);
    }

    // ---- Booking side -------------------------------------------------------------------------

    /** Uses a link once, only on the booking page it was made for. */
    public function redeem(string $token, BookingPage $page): ?array
    {
        if (strlen($token) !== 40) {
            return null;
        }
        $claimed = $this->db()->table('ai_chat_handoffs')->where('token_hash', hash('sha256', $token))->where('booking_page_id', $page->id)
            ->whereNull('used_at')->where('expires_at', '>', now())->update(['used_at' => now()]);
        if (! $claimed) {
            return null;
        }
        $row = $this->db()->table('ai_chat_handoffs')->where('token_hash', hash('sha256', $token))->first();

        return ['chat_id' => $row->chat_id, 'page_id' => (int) $page->id, 'name' => $row->name, 'email' => $row->email,
            'until' => now()->addMinutes(self::SESSION_MINUTES)->getTimestamp()];
    }

    /** Valid hand-off details in the session, for this booking page. */
    public static function fromSession(?array $handoff, BookingPage $page): ?array
    {
        return $handoff && ($handoff['page_id'] ?? null) === (int) $page->id && ($handoff['until'] ?? 0) > now()->getTimestamp() ? $handoff : null;
    }

    /** Tells the chat that the visitor booked, in the visitor's own time zone. */
    public function booked(string $chatId, BookingAttendee $attendee): void
    {
        $chat = $this->db()->table('ai_chats')->where('id', $chatId)->first();
        if (! $chat) {
            return;
        }
        $booking = $attendee->booking;
        $when = Carbon::parse($booking->starts_at)->setTimezone($attendee->timezone ?: 'UTC')->isoFormat('ddd D MMM, HH:mm').' ('.($attendee->timezone ?: 'UTC').')';
        $title = (string) ($booking->eventType?->title ?? 'Meeting');
        $status = $booking->status === \App\Models\Calendar\Booking::AWAITING_PAYMENT ? 'held until payment' : ($booking->status === \App\Models\Calendar\Booking::PENDING ? 'requested' : 'booked');
        $this->db()->table('ai_chat_messages')->insert(['chat_id' => $chatId, 'role' => 'system', 'body' => mb_substr($title.' '.$status.' for '.$when.'.', 0, 300), 'created_at' => now()]);
        $this->db()->table('ai_chats')->where('id', $chatId)->update(['last_message_at' => now(), 'updated_at' => now()]);
    }
}
