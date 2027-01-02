<?php

declare(strict_types=1);

namespace App\Services\Calendar\Video;

use App\Models\Calendar\Booking;
use App\Models\Calendar\Connection;
use App\Models\Calendar\EventType;
use App\Models\User;
use App\Services\Accounts;
use App\Services\GoogleApp;
use App\Services\ToolSwitches;

/** Google Meet for bookings: every booking gets its own link, made in the Google account the host connected. */
final class GoogleMeet
{
    public function __construct(private readonly GoogleApp $google, private readonly Accounts $accounts) {}

    /** Needs no plan: a Google account is all a host has to bring. */
    public function on(): bool
    {
        return $this->google->ready() && app(ToolSwitches::class)->on('calendar.meet');
    }

    public function connected(string $workspaceId, int $userId): bool
    {
        return Connection::query()->whereIn('workspace_id', $this->accounts->parts($workspaceId))->where(['user_id' => $userId, 'provider' => 'google', 'status' => Connection::ACTIVE])->exists();
    }

    /** Names of the hosts who have not connected Google yet. @param list<int> $hosts @return list<string> */
    public function missing(string $workspaceId, array $hosts): array
    {
        $without = array_filter($hosts, fn (int $id): bool => ! $this->connected($workspaceId, $id));

        return User::query()->whereIn('id', $without)->orderBy('name')->pluck('name')->all();
    }

    /** Is this a confirmed Meet booking whose link is still to come? */
    public static function waits(Booking $booking): bool
    {
        return $booking->location === EventType::LOCATION_MEET && $booking->status === Booking::CONFIRMED && blank($booking->location_details);
    }
}
