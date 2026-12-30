<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Calendar\Schedule;
use App\Services\Calendar\Schedules;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

/**
 * When a chatbot's team is there: its own weekly hours, or a saved set of calendar hours with its special
 * dates. A day can have several ranges; one that ends at or before it starts runs past midnight (a night shift
 * such as 22:00–06:00). No hours at all means always open.
 */
final class BusinessHours
{
    public const DAYS = ['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'];

    public const DEFAULT_OFFLINE = 'We are away right now. Our team is here {hours}. Leave your message and we will reply here.';

    /** The offline note repeats at most this often in one chat. */
    public const OFFLINE_GAP_HOURS = 6;

    /**
     * A day holds one range, ["09:00", "18:00"], or a list of ranges.
     *
     * @param  array<string, array>|null  $hours
     * @param  array<string, list<array{0:string,1:string}>>  $dates  hours of single dates, which replace that weekday's
     */
    public function __construct(private readonly ?array $hours, private readonly string $timezone, private readonly array $dates = []) {}

    public static function for(object $deployment): self
    {
        if (! empty($deployment->schedule_id)) {
            $schedule = Schedule::query()->where('workspace_id', $deployment->workspace_id)->find($deployment->schedule_id);
            if ($schedule) {
                return self::ofSchedule($schedule);
            }
        }
        $hours = is_string($deployment->hours ?? null) ? json_decode($deployment->hours, true) : ($deployment->hours ?? null);
        $tz = self::validZone($deployment->timezone ?? null) ? $deployment->timezone : 'UTC';

        return new self(is_array($hours) ? $hours : null, $tz);
    }

    public static function ofSchedule(Schedule $schedule): self
    {
        $pairs = fn (array $ranges) => array_map(fn ($r) => [$r['start'], $r['end']], array_values($ranges));
        $dates = [];
        foreach ($schedule->overrides ?: [] as $date => $value) {
            if (! empty($value['closed'])) {
                $dates[$date] = [];
            } elseif (isset($value['ranges'])) {
                $dates[$date] = $pairs($value['ranges']);
            }
        }

        return new self(array_map($pairs, $schedule->weekly ?: []), $schedule->timezone, $dates);
    }

    public static function validZone(?string $tz): bool
    {
        return $tz !== null && in_array($tz, DateTimeZone::listIdentifiers(), true);
    }

    public function set(): bool
    {
        return $this->hours !== null;
    }

    public function open(?CarbonImmutable $at = null): bool
    {
        if ($this->hours === null) {
            return true;
        }
        $now = ($at ?? CarbonImmutable::now())->setTimezone($this->timezone);
        $minute = $now->hour * 60 + $now->minute;
        foreach ($this->ranges($now) as [$from, $to]) {
            if ($to > $from ? ($minute >= $from && $minute < $to) : $minute >= $from) {
                return true;
            }
        }
        // Yesterday's night shift still running after midnight.
        foreach ($this->ranges($now->subDay()) as [$from, $to]) {
            if ($to <= $from && $minute < $to) {
                return true;
            }
        }

        return false;
    }

    /** "Mon–Fri 09:00–13:00 and 14:00–18:00, Sat 10:00–14:00 (Asia/Kolkata)" */
    public function summary(?CarbonImmutable $at = null): string
    {
        if ($this->hours === null) {
            return 'at any time';
        }
        $groups = [];
        foreach (array_keys(self::DAYS) as $day) {
            $r = $this->text($this->pairs($this->hours[$day] ?? null));
            $last = array_key_last($groups);
            if ($r !== null && $last !== null && $groups[$last]['r'] === $r && $groups[$last]['end'] === $this->previous($day)) {
                $groups[$last]['end'] = $day;
            } elseif ($r !== null) {
                $groups[] = ['start' => $day, 'end' => $day, 'r' => $r];
            }
        }
        $parts = array_map(fn ($g) => self::DAYS[$g['start']].($g['end'] !== $g['start'] ? '–'.self::DAYS[$g['end']] : '').' '.$g['r'], $groups);
        // A special date is worth saying only on the day itself.
        $today = ($at ?? CarbonImmutable::now())->setTimezone($this->timezone)->format('Y-m-d');
        if (isset($this->dates[$today])) {
            $special = $this->text($this->pairs($this->dates[$today]));
            if ($special !== null || $parts !== []) {
                $parts[] = $special === null ? 'closed today' : 'today '.$special;
            }
        }

        return $parts === [] ? 'by appointment only' : implode(', ', $parts).' ('.$this->timezone.')';
    }

    public function offlineMessage(?string $template): string
    {
        return str_replace('{hours}', $this->summary(), $template ?: self::DEFAULT_OFFLINE);
    }

    private function previous(string $day): string
    {
        $keys = array_keys(self::DAYS);

        return $keys[(array_search($day, $keys, true) + 6) % 7];
    }

    /** One stored range or a list of them, as a list of valid ranges. @return list<array{0:string,1:string}> */
    private function pairs(mixed $value): array
    {
        if (! is_array($value) || $value === []) {
            return [];
        }
        $list = is_array(reset($value)) ? $value : [$value];

        return array_values(array_filter($list, fn ($r) => is_array($r) && count($r) === 2 && self::minutes($r[0] ?? null) !== null
            && self::minutes($r[1] ?? null) !== null && $r[0] !== $r[1]));
    }

    private function text(array $pairs): ?string
    {
        return $pairs === [] ? null : implode(' and ', array_map(fn ($r) => $r[0].'–'.$r[1], $pairs));
    }

    /** The ranges of one local date, in minutes from midnight. @return list<array{0:int,1:int}> */
    private function ranges(CarbonImmutable $day): array
    {
        $value = $this->dates[$day->format('Y-m-d')] ?? $this->hours[array_keys(self::DAYS)[$day->dayOfWeekIso - 1]] ?? null;

        return array_map(fn ($r) => [self::minutes($r[0]), self::minutes($r[1])], $this->pairs($value));
    }

    private static function minutes(mixed $time): ?int
    {
        return is_string($time) && preg_match('/^(?:([01]\d|2[0-3]):([0-5]\d)|24:00)$/', $time, $m) ? (isset($m[1]) ? (int) $m[1] * 60 + (int) $m[2] : 1440) : null;
    }

    /**
     * Validates form input into stored hours, or null for "always open". A day is
     * days[mon][open] with days[mon][ranges][0][from|to], or a single days[mon][from|to].
     */
    public static function fromInput(bool $enabled, array $days): ?array
    {
        if (! $enabled) {
            return null;
        }
        $out = [];
        foreach (self::DAYS as $day => $name) {
            $d = is_array($days[$day] ?? null) ? $days[$day] : [];
            if (empty($d['open'])) {
                continue;
            }
            $ranges = [];
            foreach (array_slice(is_array($d['ranges'] ?? null) ? $d['ranges'] : [$d], 0, Schedules::MAX_RANGES) as $r) {
                $from = is_string($r['from'] ?? null) ? $r['from'] : '';
                $to = is_string($r['to'] ?? null) ? $r['to'] : '';
                if ($from === '' && $to === '') {
                    continue;
                }
                if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $from) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $to) || $from === $to) {
                    throw ValidationException::withMessages(['hours' => 'Give '.$name.' a start and end time that differ.']);
                }
                $ranges[] = [$from, $to];
            }
            if ($ranges === []) {
                throw ValidationException::withMessages(['hours' => $name.' is open but has no hours. Add hours or untick the day.']);
            }
            usort($ranges, fn ($a, $b) => strcmp($a[0], $b[0]));
            // Only the last range of a day can run past midnight, so an earlier one must end before the next starts.
            for ($i = 1; $i < count($ranges); $i++) {
                if ($ranges[$i - 1][1] <= $ranges[$i - 1][0] || $ranges[$i - 1][1] > $ranges[$i][0]) {
                    throw ValidationException::withMessages(['hours' => $name.': the time ranges overlap.']);
                }
            }
            $out[$day] = count($ranges) === 1 ? $ranges[0] : $ranges;
        }

        return $out;
    }
}
