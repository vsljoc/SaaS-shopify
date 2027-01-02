<?php

declare(strict_types=1);

namespace App\Services\Calendar\Sync;

use App\Mail\CalendarSyncProblemMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\Connection;
use App\Models\Calendar\Schedule;
use App\Services\Ai\AiPlans;
use App\Services\Calendar\Ics;
use App\Services\Calendar\Video\GoogleMeet;
use App\Services\ToolSwitches;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Two-way sync with hosts' own calendars.
 *
 * In:  the host's other events block time on booking pages. Only start, end and the provider's id are kept,
 *      never titles. Free, declined and cancelled events do not block. Our own booking events are not read
 *      back as busy. A full reload runs daily (so the window moves forward), "changes since" in between.
 * Out: a confirmed booking becomes one event; a move changes it; a cancel removes it.
 * When access is withdrawn the connection is marked "needs reconnecting", the host is told once,
 * and the last known busy times keep blocking.
 */
class CalendarSync
{
    public const FEATURE = 'calendar.sync';

    /** @var array<string, CalendarProvider> */
    private array $providers;

    public function __construct(private readonly AiPlans $plans, ?array $providers = null)
    {
        $this->providers = $providers ?? ['google' => GoogleCalendar::fromConfig(), 'microsoft' => MicrosoftCalendar::fromConfig()];
    }

    public function provider(string $name): CalendarProvider
    {
        return $this->providers[$name] ?? throw new \InvalidArgumentException('Unknown calendar provider.');
    }

    /** @return list<string> providers with an OAuth app configured */
    public function configured(): array
    {
        return array_keys(array_filter($this->providers, fn (CalendarProvider $p) => $p->enabled()));
    }

    public function availableFor(string $workspaceId): bool
    {
        return $this->configured() !== [] && app(ToolSwitches::class)->on('calendar.sync') && $this->plans->limit($workspaceId, self::FEATURE) > 0;
    }

    private function db()
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** A working access token, refreshed when about to expire. */
    public function accessToken(Connection $c): string
    {
        if ($c->access_token && $c->token_expires_at && $c->token_expires_at->greaterThan(now()->addMinute())) {
            return $c->access_token;
        }
        if (! $c->refresh_token) {
            $this->needsReconnect($c, 'The link has no long-term access. Connect again.');
            throw new AuthRevoked('No refresh token.');
        }
        try {
            $t = $this->provider($c->provider)->refresh($c->refresh_token);
        } catch (AuthRevoked $e) {
            $this->needsReconnect($c, $e->getMessage());
            throw $e;
        }
        $c->forceFill([
            'access_token' => $t['access'], 'refresh_token' => $t['refresh'] ?? $c->refresh_token,
            'token_expires_at' => now()->addSeconds(max(60, $t['expires_in'] - 30)),
        ])->save();

        return $t['access'];
    }

    public function needsReconnect(Connection $c, string $reason): void
    {
        $wasActive = $c->isActive();
        $c->forceFill(['status' => Connection::NEEDS_RECONNECT, 'last_error' => mb_substr($reason, 0, 300), 'access_token' => null])->save();
        if ($wasActive && $c->user) {
            // Told once, when it breaks; not on every later try.
            Mail::to($c->user->email, $c->user->name)->queue(new CalendarSyncProblemMail($c));
        }
    }

    /** Read the host's busy times. Returns how many busy blocks are stored afterwards. */
    public function syncBusy(Connection $c): int
    {
        if (! $c->isActive() || ! $c->check_busy) {
            return 0;
        }
        $zone = Schedule::query()->where(['workspace_id' => $c->workspace_id, 'user_id' => $c->user_id, 'is_default' => true])->value('timezone') ?? 'UTC';
        $from = now()->subDay()->getTimestamp();
        $to = now()->addDays((int) config('calendar_sync.days_ahead', 365))->getTimestamp();
        $full = ! $c->sync_token || ! $c->full_synced_at || $c->full_synced_at->lessThan(now()->subDay());
        $access = $this->accessToken($c);
        $provider = $this->provider($c->provider);

        try {
            $result = $provider->changes($access, $full ? null : $c->sync_token, $from, $to, $zone);
        } catch (SyncTokenExpired) {
            $full = true;
            $result = $provider->changes($access, null, $from, $to, $zone);
        } catch (AuthRevoked $e) {
            $this->needsReconnect($c, $e->getMessage());
            throw $e;
        }

        // Our own booking events are already counted as bookings.
        $own = $this->db()->table('cal_booking_external_events')->where('connection_id', $c->id)->pluck('external_id')->flip();
        $this->db()->transaction(function () use ($c, $result, $full, $own) {
            if ($full) {
                $this->db()->table('cal_busy_times')->where('connection_id', $c->id)->delete();
            }
            $rows = [];
            foreach ($result['events'] as $e) {
                if ($e['id'] === '') {
                    continue;
                }
                if ($e['removed'] || isset($own[$e['id']])) {
                    if (! $full) {
                        $this->db()->table('cal_busy_times')->where(['connection_id' => $c->id, 'external_id' => $e['id']])->delete();
                    }

                    continue;
                }
                $rows[$e['id']] = [
                    'connection_id' => $c->id, 'user_id' => $c->user_id, 'external_id' => mb_substr($e['id'], 0, 255),
                    'starts_at' => gmdate('Y-m-d H:i:s', $e['start']), 'ends_at' => gmdate('Y-m-d H:i:s', $e['end']),
                ];
            }
            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                $this->db()->table('cal_busy_times')->upsert($chunk, ['connection_id', 'external_id'], ['starts_at', 'ends_at']);
            }
            $c->forceFill(array_filter([
                'sync_token' => $result['token'] ?? null, 'last_synced_at' => now(), 'full_synced_at' => $full ? now() : null,
            ]) + ['last_error' => null])->save();
        });

        return $this->db()->table('cal_busy_times')->where('connection_id', $c->id)->count();
    }

    /** Make the host's calendar match this booking. Safe to run any number of times. */
    public function pushBooking(Booking $booking): void
    {
        $booking->loadMissing(['attendees', 'host:id,name']);
        $mappings = $this->db()->table('cal_booking_external_events')->where('booking_id', $booking->id)->get()->keyBy('connection_id');
        $connections = Connection::query()->with('user:id,name,email')
            ->where(fn ($q) => $q->where(['workspace_id' => $booking->workspace_id, 'user_id' => $booking->host_id])
                ->orWhereIn('id', $mappings->keys()))
            // Google first: a guest may be waiting for the Meet link.
            ->orderBy('provider')->get();

        foreach ($connections as $c) {
            $mapping = $mappings[$c->id] ?? null;
            // Shown while the booking holds the time with this host; gone once cancelled or handed to someone else.
            $wanted = $booking->status === Booking::CONFIRMED && $c->user_id === $booking->host_id;
            $keep = in_array($booking->status, [Booking::COMPLETED, Booking::NO_SHOW], true) && $c->user_id === $booking->host_id;
            if (! $c->isActive() || $keep || (! $wanted && ! $mapping)) {
                continue;
            }
            // A Meet link lives in an event, so that one is made even when bookings are not copied to this calendar.
            $meet = $wanted && $c->provider === 'google' && GoogleMeet::waits($booking);
            if ($wanted && ! $c->add_bookings && ! $mapping && ! $meet) {
                continue;
            }
            try {
                $access = $this->accessToken($c);
                if (! $wanted) {
                    $this->provider($c->provider)->deleteEvent($access, $mapping->external_id);
                    $this->db()->table('cal_booking_external_events')->where('id', $mapping->id)->delete();

                    continue;
                }
                if ($mapping && (int) $mapping->synced_sequence === (int) $booking->sequence && ! $meet) {
                    continue;
                }
                $id = $this->provider($c->provider)->upsertEvent($access, $mapping?->external_id, $booking->uid.':'.$c->id, $this->eventFor($booking));
                // Saved straight away and checked before any create, so a retry updates instead of copying.
                $this->db()->table('cal_booking_external_events')->upsert(
                    [['booking_id' => $booking->id, 'connection_id' => $c->id, 'external_id' => $id, 'synced_sequence' => (int) $booking->sequence, 'created_at' => now(), 'updated_at' => now()]],
                    ['booking_id', 'connection_id'], ['external_id', 'synced_sequence', 'updated_at'],
                );
                // The event now stands for a booking; it must not also count as outside busy time.
                $this->db()->table('cal_busy_times')->where(['connection_id' => $c->id, 'external_id' => $id])->delete();
                if ($meet) {
                    $this->addMeetLink($booking, $c, $access, $id);
                }
            } catch (AuthRevoked $e) {
                $this->needsReconnect($c, $e->getMessage());
            } catch (ProviderFailed $e) {
                $c->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 300)])->save();
                Log::warning('Calendar sync could not update a booking event.', ['connection' => $c->id, 'booking' => $booking->id, 'reason' => $e->getMessage()]);
                throw $e; // the job tries again later
            }
        }
    }

    private function addMeetLink(Booking $booking, Connection $c, string $access, string $eventId): void
    {
        $google = $this->provider('google');
        $link = $google instanceof GoogleCalendar ? $google->meetLink($access, $eventId, $booking->uid.':'.$c->id) : null;
        if ($link === null) {
            throw new ProviderFailed('Google has not made the Meet link yet.');
        }
        // Not when it was handed to somebody else in the meantime: then the link is not theirs.
        Booking::query()->whereKey($booking->id)->where('host_id', $c->user_id)->whereNull('location_details')->update(['location_details' => $link]);
        $booking->refresh();
    }

    /** What the host sees in their own calendar. No guest emails or phone numbers. */
    private function eventFor(Booking $booking): array
    {
        $guests = $booking->attendees->where('status', BookingAttendee::CONFIRMED);
        $names = $guests->pluck('name')->take(3)->implode(', ').($guests->count() > 3 ? ' +'.($guests->count() - 3) : '');
        $open = \App\Services\Calendar\OwnAddress::platform('calendar.bookings.show', ['booking' => $booking->id, 'workspace' => $booking->workspace_id]);
        $start = $booking->room_name && $booking->host_join_key ? \App\Services\Calendar\OwnAddress::link($booking->page, 'meet.show', $booking->host_join_key) : null;

        return [
            'title' => $booking->title.($names !== '' ? ' with '.$names : ''),
            'description' => ($start ? "Start the video meeting: {$start}\n\n" : '').'Open the booking: '.$open,
            'location' => $start ?? Ics::where($booking),
            'start' => $booking->starts_at->getTimestamp(), 'end' => $booking->ends_at->getTimestamp(),
        ];
    }

    /** Does this host have anything to keep in step? Saves queueing work for everyone else. */
    public function hasLinks(Booking $booking): bool
    {
        return $booking->host_id && (Connection::query()->where(['workspace_id' => $booking->workspace_id, 'user_id' => $booking->host_id])->exists()
            || $this->db()->table('cal_booking_external_events')->where('booking_id', $booking->id)->exists());
    }

    /**
     * Busy times for these people from every calendar they connected that checks for conflicts,
     * including ones that need reconnecting (the last known times still hold).
     *
     * @param  list<int>  $userIds
     * @return array<int, list<array{start:int, end:int}>>
     */
    public static function busyFor(array $userIds, int $from, int $to): array
    {
        if (! $userIds) {
            return [];
        }
        $rows = DB::connection(config('tenancy.database.central_connection'))->table('cal_busy_times as b')
            ->join('cal_connections as c', 'c.id', '=', 'b.connection_id')
            ->where('c.check_busy', true)->whereIn('b.user_id', $userIds)
            ->where('b.starts_at', '<', gmdate('Y-m-d H:i:s', $to))->where('b.ends_at', '>', gmdate('Y-m-d H:i:s', $from))
            ->orderBy('b.starts_at')->limit(5000)->get(['b.user_id', 'b.starts_at', 'b.ends_at']);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->user_id][] = [
                'start' => CarbonImmutable::parse($r->starts_at, 'UTC')->getTimestamp(),
                'end' => CarbonImmutable::parse($r->ends_at, 'UTC')->getTimestamp(),
            ];
        }

        return $out;
    }

}
