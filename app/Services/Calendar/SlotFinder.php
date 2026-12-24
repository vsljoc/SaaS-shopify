<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Free-slot calculation, ported from the build pack's slots.mjs.
 *
 * A host is a plain array:
 *   id, weight,
 *   schedule: { timezone, weekly: {mon: [{start, end}]}, overrides: {'Y-m-d': {closed} | {ranges} | {blocks}} },
 *   holidays: ['Y-m-d'],
 *   bookings: [{start, end, eventTypeId, bufferBefore, bufferAfter, taken}]  (live meetings only; taken = seats used)
 *   busy:     [{start, end}]
 * Times are UTC seconds (ISO strings are accepted too).
 */
final class SlotFinder
{
    private const MIN = Clock::MINUTE;

    /** @var array<string, list<array{s:int,e:int}>> */
    private array $windows = [];

    private static function overlaps(int $aStart, int $aEnd, int $bStart, int $bEnd): bool
    {
        return $aStart < $bEnd && $aEnd > $bStart;
    }

    /** Working windows of one local date, before bookings are taken into account. */
    private function windowsOn(array $host, string $date): array
    {
        $key = ($host['id'] ?? '').'|'.$date;
        if (isset($this->windows[$key])) {
            return $this->windows[$key];
        }
        $schedule = $host['schedule'];
        if (in_array($date, $host['holidays'] ?? [], true)) {
            return $this->windows[$key] = [];
        }
        $override = $schedule['overrides'][$date] ?? null;
        if (! empty($override['closed'])) {
            return $this->windows[$key] = [];
        }
        // An override that only holds "blocks" must not open a day that is normally closed.
        $ranges = $override['ranges'] ?? $schedule['weekly'][Clock::weekday($date)] ?? [];
        $out = [];
        foreach ($ranges as $r) {
            $s = Clock::zonedToUtc($date, $r['start'], $schedule['timezone']);
            $e = Clock::zonedToUtc($date, $r['end'], $schedule['timezone']);
            if ($e > $s) {
                $out[] = ['s' => $s, 'e' => $e];
            }
        }

        return $this->windows[$key] = $out;
    }

    private function windowsBetween(array $host, int $from, int $to): array
    {
        $tz = $host['schedule']['timezone'];
        $last = Clock::addDays(Clock::localDate($to, $tz), 1);
        $out = [];
        for ($d = Clock::addDays(Clock::localDate($from, $tz), -1); $d <= $last; $d = Clock::addDays($d, 1)) {
            array_push($out, ...$this->windowsOn($host, $d));
        }
        usort($out, fn ($a, $b) => $a['s'] <=> $b['s']);

        return $out;
    }

    /** Join touching windows, so a meeting may run across 13:00 in 09–13 + 13–18, or across midnight. */
    private static function merge(array $windows): array
    {
        $out = [];
        foreach ($windows as $w) {
            $last = count($out) - 1;
            if ($last >= 0 && $w['s'] <= $out[$last]['e']) {
                $out[$last]['e'] = max($out[$last]['e'], $w['e']);
            } else {
                $out[] = $w;
            }
        }

        return $out;
    }

    private static function blocksAround(array $host, int $start, int $end): array
    {
        $tz = $host['schedule']['timezone'];
        $out = [];
        for ($d = Clock::localDate($start, $tz); $d <= Clock::localDate($end, $tz); $d = Clock::addDays($d, 1)) {
            foreach ($host['schedule']['overrides'][$d]['blocks'] ?? [] as $b) {
                $out[] = ['s' => Clock::zonedToUtc($d, $b['start'], $tz), 'e' => Clock::zonedToUtc($d, $b['end'], $tz)];
            }
        }

        return $out;
    }

    /** Seats already taken in the group session that starts and ends at exactly these times. */
    public static function seatsTaken(array $host, array $eventType, int $start, int $end): int
    {
        $taken = 0;
        foreach ($host['bookings'] ?? [] as $b) {
            if (($b['eventTypeId'] ?? null) === $eventType['id'] && Clock::toTs($b['start']) === $start && Clock::toTs($b['end']) === $end) {
                $taken += (int) ($b['taken'] ?? 1);
            }
        }

        return $taken;
    }

    private static function limitReached(array $host, array $eventType, int $start): bool
    {
        if (empty($eventType['maxPerDay']) && empty($eventType['maxPerWeek'])) {
            return false;
        }
        $tz = $host['schedule']['timezone'];
        $date = Clock::localDate($start, $tz);
        // Count sessions, not people: ten attendees of one group session are one meeting.
        $starts = [];
        foreach ($host['bookings'] ?? [] as $b) {
            if (($b['eventTypeId'] ?? null) === $eventType['id']) {
                $starts[Clock::toTs($b['start'])] = true;
            }
        }
        unset($starts[$start]); // joining an existing group session does not add a meeting
        $dates = array_map(fn ($s) => Clock::localDate($s, $tz), array_keys($starts));
        if (! empty($eventType['maxPerDay']) && count(array_filter($dates, fn ($d) => $d === $date)) >= $eventType['maxPerDay']) {
            return true;
        }
        $week = Clock::weekStart($date);

        return ! empty($eventType['maxPerWeek']) && count(array_filter($dates, fn ($d) => Clock::weekStart($d) === $week)) >= $eventType['maxPerWeek'];
    }

    /** Is this host free for this exact time? Used for the slot list and again inside the booking transaction. */
    public function isHostFree(array $host, array $eventType, int|string $start, int|string $end, int|string|null $now = null): bool
    {
        $this->windows = []; // the memo only lives for one calculation, never across schedule changes

        return $this->freeAt($host, $eventType, $start, $end, $now);
    }

    private function freeAt(array $host, array $eventType, int|string $start, int|string $end, int|string|null $now): bool
    {
        $s = Clock::toTs($start);
        $e = Clock::toTs($end);
        $current = $now === null ? Carbon::now()->getTimestamp() : Clock::toTs($now);
        if ($s < $current + ($eventType['minNoticeMinutes'] ?? 0) * self::MIN) {
            return false;
        }
        if ($s > $current + ($eventType['maxAdvanceDays'] ?? 60) * 1440 * self::MIN) {
            return false;
        }
        $inside = false;
        foreach (self::merge($this->windowsBetween($host, $s, $e)) as $w) {
            if ($w['s'] <= $s && $w['e'] >= $e) {
                $inside = true;
                break;
            }
        }
        if (! $inside) {
            return false;
        }
        foreach (self::blocksAround($host, $s, $e) as $b) {
            if (self::overlaps($s, $e, $b['s'], $b['e'])) {
                return false;
            }
        }
        $before = ($eventType['bufferBefore'] ?? 0) * self::MIN;
        $after = ($eventType['bufferAfter'] ?? 0) * self::MIN;
        foreach ($host['busy'] ?? [] as $b) {
            if (self::overlaps($s - $before, $e + $after, Clock::toTs($b['start']), Clock::toTs($b['end']))) {
                return false;
            }
        }
        $isGroup = $eventType['kind'] === 'group';
        foreach ($host['bookings'] ?? [] as $b) {
            $bs = Clock::toTs($b['start']);
            $be = Clock::toTs($b['end']);
            if ($isGroup && ($b['eventTypeId'] ?? null) === $eventType['id'] && $bs === $s && $be === $e) {
                continue; // the same session: seats decide
            }
            if (self::overlaps($s - $before, $e + $after, $bs, $be)) {
                return false;
            }
            if (self::overlaps($s, $e, $bs - ($b['bufferBefore'] ?? 0) * self::MIN, $be + ($b['bufferAfter'] ?? 0) * self::MIN)) {
                return false;
            }
        }
        if ($isGroup && self::seatsTaken($host, $eventType, $s, $e) >= ($eventType['seats'] ?? 1)) {
            return false;
        }

        return ! self::limitReached($host, $eventType, $s);
    }

    /** Start times offered by one host's working hours, before checking whether they are free. */
    private function candidateStarts(array $host, array $eventType, int $duration, int $from, int $until): array
    {
        $step = ($eventType['slotInterval'] ?? null ?: intdiv($duration, self::MIN)) * self::MIN;
        $out = [];
        foreach ($this->windowsBetween($host, $from, $until) as $w) {
            for ($t = $w['s']; $t + $duration <= $w['e']; $t += $step) {
                if ($t >= $from && $t < $until) {
                    $out[] = $t;
                }
            }
        }

        return $out;
    }

    /**
     * Every bookable slot between two instants. one_on_one and group take one host;
     * round_robin shows a time when ANY host is free.
     *
     * @return list<array{start:int, end:int, hostIds:list<int|string>, seatsLeft?:int}>
     */
    public function listSlots(array $eventType, array $hosts, int|string $from, int|string $to, int|string|null $now = null, ?int $duration = null): array
    {
        $this->windows = [];
        $minutes = $duration ?? $eventType['durations'][0];
        if (! in_array($minutes, $eventType['durations'], true)) {
            throw new InvalidArgumentException('This duration is not offered.');
        }
        $length = $minutes * self::MIN;
        $fromTs = Clock::toTs($from);
        $untilTs = Clock::toTs($to);
        $current = $now === null ? Carbon::now()->getTimestamp() : Clock::toTs($now);
        $starts = [];
        foreach ($hosts as $h) {
            foreach ($this->candidateStarts($h, $eventType, $length, $fromTs, $untilTs) as $t) {
                $starts[$t] = true;
            }
        }
        ksort($starts);
        $slots = [];
        foreach (array_keys($starts) as $s) {
            $free = array_values(array_filter($hosts, fn ($h) => $this->freeAt($h, $eventType, $s, $s + $length, $current)));
            if (! $free) {
                continue;
            }
            $slot = ['start' => $s, 'end' => $s + $length, 'hostIds' => array_column($free, 'id')];
            if ($eventType['kind'] === 'group') {
                $slot['seatsLeft'] = ($eventType['seats'] ?? 1) - self::seatsTaken($free[0], $eventType, $s, $s + $length);
            }
            $slots[] = $slot;
        }

        return $slots;
    }

    /** Round robin with weights: random, but weight 2 gets about twice as many meetings as weight 1. */
    public static function pickWeighted(array $freeHosts, ?callable $random = null): int|string|null
    {
        if (! $freeHosts) {
            return null;
        }
        $random ??= fn () => mt_rand() / (mt_getrandmax() + 1);
        $total = array_sum(array_map(fn ($h) => max(0, $h['weight'] ?? 1), $freeHosts));
        if ($total <= 0) {
            return $freeHosts[0]['id'];
        }
        $roll = $random() * $total;
        foreach ($freeHosts as $h) {
            $roll -= max(0, $h['weight'] ?? 1);
            if ($roll < 0) {
                return $h['id'];
            }
        }

        return $freeHosts[count($freeHosts) - 1]['id'];
    }
}
