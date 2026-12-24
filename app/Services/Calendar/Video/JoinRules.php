<?php

declare(strict_types=1);

namespace App\Services\Calendar\Video;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;

/**
 * Who may enter a meeting, and when. Each link holds a random key: one for the host, one per attendee.
 * Port of the build pack's join-rules: 404 unknown, 410 not active or over, 425 too early.
 */
final class JoinRules
{
    /** The booking and person a key belongs to, or null. Keys are compared exactly; they are random and unique. */
    public static function find(string $key): ?array
    {
        if (! preg_match('/^[a-f0-9]{48}$/', $key)) {
            return null;
        }
        $booking = Booking::query()->where('host_join_key', $key)->with('host:id,name')->first();
        if ($booking) {
            return ['booking' => $booking, 'attendee' => null];
        }
        $attendee = BookingAttendee::query()->where('join_key', $key)->with('booking.host:id,name')->first();

        return $attendee ? ['booking' => $attendee->booking, 'attendee' => $attendee] : null;
    }

    /**
     * @return array{ok:bool, status:int, message?:string, opensAt?:int, isHost?:bool, identity?:string, name?:string, ttl?:int}
     */
    public static function decide(Booking $booking, ?BookingAttendee $attendee, int $now, int $early, int $late): array
    {
        if ($booking->room_name === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Meeting not found.'];
        }
        if ($booking->status !== Booking::CONFIRMED || $booking->room_closed_at !== null
            || ($attendee && ($attendee->status === BookingAttendee::CANCELLED || $attendee->removed_at !== null))) {
            return ['ok' => false, 'status' => 410, 'message' => $booking->status === Booking::COMPLETED || $booking->room_closed_at ? 'This meeting has ended.' : 'This meeting is not active.'];
        }
        $start = $booking->starts_at->getTimestamp();
        $end = $booking->ends_at->getTimestamp();
        if ($now < $start - $early * 60) {
            return ['ok' => false, 'status' => 425, 'message' => "You can join {$early} minutes before the start.", 'opensAt' => $start - $early * 60];
        }
        if ($now > $end + $late * 60) {
            return ['ok' => false, 'status' => 410, 'message' => 'This meeting has ended.'];
        }

        return [
            'ok' => true, 'status' => 200, 'isHost' => $attendee === null,
            // Unique per room: a second connection with the same identity replaces the first.
            'identity' => $attendee ? 'guest-'.$attendee->id : 'host-'.$booking->host_id,
            'name' => $attendee ? $attendee->name : ($booking->host?->name ?? 'Host'),
            // The pass outlives the end, so a dropped connection can rejoin.
            'ttl' => $end + $late * 60 - $now,
        ];
    }
}
