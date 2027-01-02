<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\EventType;
use DateTimeInterface;

/**
 * Calendar files (RFC 5545). A booking keeps the SAME uid for its whole life and raises its sequence
 * on every change, so a move updates the calendar entry and a cancel removes it instead of adding a copy.
 */
final class Ics
{
    public const MIME = 'text/calendar; charset=UTF-8';

    /** One invitation for one person: the guest sees only themselves, never the other guests. */
    public static function forBooking(Booking $booking, string $recipient, ?BookingAttendee $attendee, string $method = 'REQUEST', bool $gone = false): string
    {
        // $gone: the meeting goes on, but not for this person, and its links are no longer theirs.
        $cancelled = $gone || $booking->status === Booking::CANCELLED || $booking->status === Booking::NO_SHOW
            || ($recipient === 'attendee' && $attendee?->status === BookingAttendee::CANCELLED);
        $method = $cancelled && $method === 'REQUEST' ? 'CANCEL' : $method;

        $link = null;
        if ($recipient === 'attendee' && $attendee) {
            $link = $booking->room_name && $attendee->join_key ? OwnAddress::link($booking->page, 'meet.show', $attendee->join_key) : null;
            $manage = OwnAddress::link($booking->page, 'booking.manage', $attendee->manage_key);
        } else {
            $link = ! $gone && $booking->room_name && $booking->host_join_key ? OwnAddress::link($booking->page, 'meet.show', $booking->host_join_key) : null;
            $manage = OwnAddress::platform('calendar.bookings.show', ['booking' => $booking->id, 'workspace' => $booking->workspace_id]);
        }
        $people = $recipient === 'attendee'
            ? ($attendee ? [$attendee] : [])
            : $booking->attendees->where('status', BookingAttendee::CONFIRMED)->values()->all();

        $event = [
            'uid' => $booking->uid, 'sequence' => (int) $booking->sequence, 'cancelled' => $cancelled,
            'tentative' => $booking->status === Booking::PENDING,
            'start' => $booking->starts_at, 'end' => $booking->ends_at,
            'title' => $recipient === 'host' && count($people) === 1 ? $booking->title.' with '.$people[0]->name : $booking->title,
            'description' => self::description($booking, $link, $manage),
            'location' => $link ?? self::where($booking),
            'url' => $link ?? $manage,
            // The host's own address stays private: the invitation comes from the platform, in the host's name.
            'organizer' => ['name' => $booking->host?->name ?? config('app.name'), 'email' => (string) config('mail.from.address')],
            'attendees' => array_map(fn ($a) => ['name' => $a->name, 'email' => $a->email], $people),
        ];

        return self::calendar($method, [$event]);
    }

    /** A whole calendar of events, e.g. a host's subscription feed. */
    public static function calendar(string $method, array $events, ?string $name = null): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.self::text((string) config('app.name')).'//Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:'.$method];
        if ($name !== null) {
            $lines[] = 'X-WR-CALNAME:'.self::text($name);
            $lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT15M';
            $lines[] = 'X-PUBLISHED-TTL:PT15M';
        }
        $now = self::stamp(now());
        foreach ($events as $e) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.$e['uid'];
            $lines[] = 'SEQUENCE:'.(int) ($e['sequence'] ?? 0);
            $lines[] = 'DTSTAMP:'.$now;
            $lines[] = 'DTSTART:'.self::stamp($e['start']);
            $lines[] = 'DTEND:'.self::stamp($e['end']);
            $lines[] = 'SUMMARY:'.self::text($e['title']);
            if (! empty($e['description'])) {
                $lines[] = 'DESCRIPTION:'.self::text($e['description']);
            }
            if (! empty($e['location'])) {
                $lines[] = 'LOCATION:'.self::text($e['location']);
            }
            if (! empty($e['url'])) {
                $lines[] = 'URL:'.self::clean($e['url']);
            }
            if (! empty($e['organizer']['email'])) {
                $lines[] = 'ORGANIZER;CN='.self::param($e['organizer']['name']).':mailto:'.self::clean($e['organizer']['email']);
            }
            foreach ($e['attendees'] ?? [] as $a) {
                $lines[] = 'ATTENDEE;CN='.self::param($a['name']).';ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED:mailto:'.self::clean($a['email']);
            }
            $lines[] = 'STATUS:'.(! empty($e['cancelled']) ? 'CANCELLED' : (! empty($e['tentative']) ? 'TENTATIVE' : 'CONFIRMED'));
            $lines[] = 'TRANSP:OPAQUE';
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    public static function where(Booking $booking): string
    {
        $label = EventType::LOCATIONS[$booking->location] ?? $booking->location;

        return $booking->location_details && $booking->status === Booking::CONFIRMED ? $label.': '.$booking->location_details : $label;
    }

    private static function description(Booking $booking, ?string $link, string $manage): string
    {
        $parts = [];
        if ($link) {
            $parts[] = 'Join the video meeting: '.$link;
        } elseif ($booking->location_details && $booking->status === Booking::CONFIRMED) {
            $parts[] = self::where($booking);
        }
        $parts[] = 'Details, moving or cancelling: '.$manage;

        return implode("\n\n", $parts);
    }

    private static function stamp(DateTimeInterface $at): string
    {
        return \Carbon\CarbonImmutable::instance($at)->utc()->format('Ymd\THis\Z');
    }

    /** Escaped text value. */
    private static function text(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], self::strip($value, keepNewlines: true));
    }

    /** Quoted parameter value: quotes and line breaks are not allowed inside. */
    private static function param(?string $value): string
    {
        return '"'.str_replace(['"', "\r", "\n"], '', self::strip((string) $value)).'"';
    }

    /** A URL or address: no characters that could end the line or start a new property. */
    private static function clean(string $value): string
    {
        return str_replace(["\r", "\n", ' '], '', self::strip($value));
    }

    private static function strip(string $value, bool $keepNewlines = false): string
    {
        return (string) preg_replace($keepNewlines ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', '', $value);
    }

    /** Lines longer than 75 bytes are folded, never splitting a multi-byte character. */
    private static function fold(string $line): string
    {
        $parts = [];
        $current = '';
        $limit = 75;
        foreach (mb_str_split($line) as $ch) {
            if (strlen($current.$ch) > $limit) {
                $parts[] = $current;
                $current = $ch;
                $limit = 74; // continuation lines start with a space
            } else {
                $current .= $ch;
            }
        }
        $parts[] = $current;

        return implode("\r\n ", $parts);
    }
}
