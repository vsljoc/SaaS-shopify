<?php

declare(strict_types=1);

namespace App\Services\Calendar\Sync;

/**
 * One outside calendar service. Implementations only talk HTTP; CalendarSync decides what to do.
 *
 * Event payload for upsertEvent: title, description, location, start (unix), end (unix).
 * Changes come back as: ['events' => [['id', 'removed' => bool, 'start' => ?int, 'end' => ?int]], 'token' => ?string].
 */
interface CalendarProvider
{
    public function enabled(): bool;

    public function authUrl(string $state, string $redirectUri): string;

    /** @return array{access:string, refresh:?string, expires_in:int, email:?string} */
    public function exchange(string $code, string $redirectUri): array;

    /**
     * @return array{access:string, refresh:?string, expires_in:int}
     *
     * @throws AuthRevoked when the person withdrew access
     */
    public function refresh(string $refreshToken): array;

    /**
     * Everything (no token) or what changed since $token. Busy blocks only: free, declined and cancelled events
     * come back as removed. All-day events are read in $zone.
     *
     * @throws SyncTokenExpired when the provider wants a full reload
     */
    public function changes(string $access, ?string $token, int $from, int $to, string $zone): array;

    /**
     * Create or update the event for a booking and return its id. $stableKey is the same on every try,
     * so a retry after a lost answer updates the event instead of making a second one.
     */
    public function upsertEvent(string $access, ?string $externalId, string $stableKey, array $event): string;

    public function deleteEvent(string $access, string $externalId): void;

    /** Best effort: tell the provider we no longer want access. */
    public function revoke(string $token): void;
}
