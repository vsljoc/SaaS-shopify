<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use DateTimeImmutable;

/** One week of bookable times, grouped by the visitor's own local dates. */
final class SlotCalendar
{
    public function __construct(private readonly SlotFinder $finder, private readonly Availability $availability) {}

    /**
     * With $byHost, the times the host may choose themselves: no notice time and no daily or weekly limit.
     * A meeting being moved keeps its own length, even when the type no longer offers it.
     *
     * @return array{days: array<string, list<array{start:string, time:string, seatsLeft:?int}>>, week:int, lastWeek:int, count:int}
     */
    public function week(EventType $type, string $tz, int $minutes, int $week, ?int $hostId = null, ?int $ignoreBookingId = null, ?BookingPage $page = null, bool $byHost = false): array
    {
        $rules = ($ignoreBookingId ? ['durations' => [$minutes]] : []) + $type->rules($byHost);
        $lastWeek = (int) ceil($type->max_advance_days / 7);
        $week = max(0, min($week, $lastWeek));
        $first = Clock::addDays(Clock::localDate(now()->getTimestamp(), $tz), 7 * $week);
        $from = Clock::zonedToUtc($first, '00:00', $tz);
        $to = Clock::zonedToUtc(Clock::addDays($first, 7), '00:00', $tz);
        $hosts = $this->availability->hostsOf($type, $hostId, $page)['hosts'];
        $view = $this->availability->load($type->workspace_id, $hosts, $from, $to, $ignoreBookingId);
        $slots = $hosts ? $this->finder->listSlots($rules, $view, $from, $to, null, $minutes) : [];
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[Clock::addDays($first, $i)] = [];
        }
        foreach ($slots as $s) {
            $local = (new DateTimeImmutable('@'.$s['start']))->setTimezone(Clock::zone($tz));
            $days[$local->format('Y-m-d')][] = ['start' => Clock::iso($s['start']), 'time' => $local->format('H:i'), 'seatsLeft' => $s['seatsLeft'] ?? null];
        }

        return ['days' => $days, 'week' => $week, 'lastWeek' => $lastWeek, 'count' => count($slots)];
    }

    /** Free start times from a local date for a number of days (the API's view), with the same rules as the page. */
    public function range(EventType $type, string $tz, int $minutes, string $fromDate, int $days): array
    {
        $from = max(Clock::zonedToUtc($fromDate, '00:00', $tz), now()->getTimestamp());
        $to = Clock::zonedToUtc(Clock::addDays($fromDate, $days), '00:00', $tz);
        if ($to <= $from) {
            return [];
        }
        $hosts = $this->availability->hostsOf($type)['hosts'];
        $view = $this->availability->load($type->workspace_id, $hosts, $from, $to);
        $slots = $hosts ? $this->finder->listSlots($type->rules(), $view, $from, $to, null, $minutes) : [];

        return array_map(fn ($s) => array_filter(['start' => Clock::iso($s['start']), 'end' => Clock::iso($s['start'] + $minutes * Clock::MINUTE), 'seats_left' => $s['seatsLeft'] ?? null], fn ($v) => $v !== null), $slots);
    }

    /** Where to show times when the visitor's own zone is not known yet: the host's. */
    public function hostTimezone(EventType $type, ?BookingPage $page = null): string
    {
        return $this->availability->hostsOf($type, null, $page)['hosts'][0]['schedule']->timezone ?? 'UTC';
    }
}
