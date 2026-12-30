<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Holiday;
use App\Models\Calendar\Schedule;

/** Reads everything the slot finder needs for a set of hosts, in a fixed number of queries. */
final class Availability
{
    /** Bookings just outside the range still matter: buffers reach into it, and weekly limits count the whole week. */
    private const MARGIN = 8 * 86400;

    /**
     * Active hosts of an event type, each with weight and resolved schedule. A host with no schedule is
     * returned under 'missing' so the owner can be warned; they are never treated as always free.
     * A booking page with its own hours uses those for every host; days off and other meetings still block.
     * Asking for one host also finds someone who took over a meeting without hosting the type; their own hours count.
     *
     * @return array{hosts: list<array{id:int, weight:int, name:string, schedule:Schedule}>, missing: list<string>}
     */
    public function hostsOf(EventType $type, ?int $onlyHostId = null, ?BookingPage $page = null): array
    {
        $members = $type->hosts()->wherePivot('is_active', true)->orderBy('cal_event_type_hosts.user_id')
            ->when($onlyHostId, fn ($q) => $q->where('users.id', $onlyHostId))->get(['users.id', 'users.name']);
        if ($onlyHostId && $members->isEmpty()) {
            $members = \App\Models\User::on(config('tenancy.database.central_connection'))->whereKey($onlyHostId)->get(['id', 'name']);
        }
        // One-on-one and group meetings have exactly one host.
        if ($type->kind !== EventType::KIND_ROUND_ROBIN) {
            $members = $members->take(1);
        }
        $defaults = Schedule::query()->where('workspace_id', $type->workspace_id)->where('is_default', true)
            ->whereIn('user_id', $members->pluck('id'))->get()->keyBy('user_id');
        // Only for meeting types on that page: another page's address must not open a type outside its own hours.
        $pageSchedule = $page?->schedule_id && $page->eventTypes()->whereKey($type->id)->exists()
            ? Schedule::query()->where('workspace_id', $type->workspace_id)->find($page->schedule_id) : null;
        $typeSchedule = $type->schedule_id ? Schedule::query()->where('workspace_id', $type->workspace_id)->find($type->schedule_id) : null;
        $hosts = [];
        $missing = [];
        foreach ($members as $m) {
            // Round robin uses each person's own hours; the others use the hours chosen on the event type.
            $schedule = $pageSchedule ?? ($type->kind === EventType::KIND_ROUND_ROBIN || ! $m->pivot
                ? ($defaults[$m->id] ?? $typeSchedule)
                : ($typeSchedule ?? $defaults[$m->id] ?? null));
            if (! $schedule) {
                $missing[] = $m->name;

                continue;
            }
            $hosts[] = ['id' => (int) $m->id, 'weight' => (int) ($m->pivot->weight ?? 1), 'name' => $m->name, 'schedule' => $schedule];
        }

        return ['hosts' => $hosts, 'missing' => $missing];
    }

    /**
     * The slot finder's view of these hosts between two instants. Bookings are read across ALL workspaces:
     * a person cannot be in two meetings at once, whoever booked them.
     *
     * @param  list<array{id:int, weight:int, schedule:Schedule}>  $hosts
     * @return list<array<string, mixed>>
     */
    public function load(string $workspaceId, array $hosts, int $from, int $to, ?int $ignoreBookingId = null): array
    {
        if (! $hosts) {
            return [];
        }
        $ids = array_column($hosts, 'id');
        $bookings = Booking::query()->whereIn('host_id', $ids)->whereIn('status', Booking::BLOCKING)
            ->where('starts_at', '<', gmdate('Y-m-d H:i:s', $to + self::MARGIN))
            ->where('ends_at', '>', gmdate('Y-m-d H:i:s', $from - self::MARGIN))
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->withCount(['attendees as taken' => fn ($q) => $q->where('status', BookingAttendee::CONFIRMED)])
            ->get(['id', 'host_id', 'event_type_id', 'starts_at', 'ends_at', 'buffer_before', 'buffer_after'])
            ->groupBy('host_id');
        $holidays = Holiday::query()->where('workspace_id', $workspaceId)->where('is_enabled', true)->whereIn('user_id', $ids)
            ->whereBetween('day', [gmdate('Y-m-d', $from - 2 * 86400), gmdate('Y-m-d', $to + 2 * 86400)])
            ->get(['user_id', 'day'])->groupBy('user_id');
        // Other events in the hosts' own Google or Outlook calendars, from every workspace they connected.
        $busy = \App\Services\Calendar\Sync\CalendarSync::busyFor($ids, $from - self::MARGIN, $to + self::MARGIN);

        return array_map(fn (array $h) => [
            'id' => $h['id'],
            'weight' => $h['weight'],
            'schedule' => ['timezone' => $h['schedule']->timezone, 'weekly' => $h['schedule']->weekly ?: [], 'overrides' => $h['schedule']->overrides ?: []],
            'holidays' => ($holidays[$h['id']] ?? collect())->map(fn ($d) => substr((string) $d->day, 0, 10))->all(),
            'bookings' => ($bookings[$h['id']] ?? collect())->map(fn (Booking $b) => [
                'id' => $b->id, 'eventTypeId' => $b->event_type_id,
                'start' => $b->starts_at->getTimestamp(), 'end' => $b->ends_at->getTimestamp(),
                'bufferBefore' => $b->buffer_before, 'bufferAfter' => $b->buffer_after, 'taken' => max(1, (int) $b->taken),
            ])->values()->all(),
            'busy' => $busy[$h['id']] ?? [],
        ], $hosts);
    }
}
