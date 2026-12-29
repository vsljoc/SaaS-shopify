<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * Weekly opening hours in one time zone. One range a day; a range that ends at or before it starts runs past
 * midnight (a night shift such as 22:00–06:00). No hours at all means always open.
 */
final class BusinessHours
{
    public const DAYS = ['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'];

    public const DEFAULT_OFFLINE = 'We are away right now. Our team is here {hours}. Leave your message and we will reply here.';

    /** The offline note repeats at most this often in one chat. */
    public const OFFLINE_GAP_HOURS = 6;

    /** @param array<string, array{0:string,1:string}>|null $hours */
    public function __construct(private readonly ?array $hours, private readonly string $timezone) {}

    public static function for(object $deployment): self
    {
        $hours = is_string($deployment->hours ?? null) ? json_decode($deployment->hours, true) : ($deployment->hours ?? null);
        $tz = self::validZone($deployment->timezone ?? null) ? $deployment->timezone : 'UTC';

        return new self(is_array($hours) ? $hours : null, $tz);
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
        $keys = array_keys(self::DAYS);
        $today = $keys[$now->dayOfWeekIso - 1];
        $yesterday = $keys[($now->dayOfWeekIso + 5) % 7];

        if ($range = $this->range($today)) {
            [$from, $to] = $range;
            if ($to > $from ? ($minute >= $from && $minute < $to) : $minute >= $from) {
                return true;
            }
        }
        // Yesterday's night shift still running after midnight.
        if ($range = $this->range($yesterday)) {
            [$from, $to] = $range;
            if ($to <= $from && $minute < $to) {
                return true;
            }
        }

        return false;
    }

    /** "Mon–Fri 09:00–18:00, Sat 10:00–14:00 (Asia/Kolkata)" */
    public function summary(): string
    {
        if ($this->hours === null) {
            return 'at any time';
        }
        $groups = [];
        foreach (array_keys(self::DAYS) as $day) {
            $r = $this->range($day) ? $this->hours[$day][0].'–'.$this->hours[$day][1] : null;
            $last = array_key_last($groups);
            if ($r !== null && $last !== null && $groups[$last]['r'] === $r && $groups[$last]['end'] === $this->previous($day)) {
                $groups[$last]['end'] = $day;
            } elseif ($r !== null) {
                $groups[] = ['start' => $day, 'end' => $day, 'r' => $r];
            }
        }
        if ($groups === []) {
            return 'by appointment only';
        }
        $parts = array_map(fn ($g) => self::DAYS[$g['start']].($g['end'] !== $g['start'] ? '–'.self::DAYS[$g['end']] : '').' '.$g['r'], $groups);

        return implode(', ', $parts).' ('.$this->timezone.')';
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

    /** @return array{0:int,1:int}|null minutes from midnight */
    private function range(string $day): ?array
    {
        $r = $this->hours[$day] ?? null;
        if (! is_array($r) || count($r) !== 2) {
            return null;
        }
        $m = fn (string $t) => preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $t, $x) ? (int) $x[1] * 60 + (int) $x[2] : null;
        $from = $m((string) $r[0]);
        $to = $m((string) $r[1]);

        return $from === null || $to === null || $from === $to ? null : [$from, $to];
    }

    /** Validates form input of the shape days[mon][open|from|to] into stored hours, or null for "always open". */
    public static function fromInput(bool $enabled, array $days): ?array
    {
        if (! $enabled) {
            return null;
        }
        $out = [];
        foreach (array_keys(self::DAYS) as $day) {
            $d = $days[$day] ?? [];
            if (empty($d['open'])) {
                continue;
            }
            $from = (string) ($d['from'] ?? '');
            $to = (string) ($d['to'] ?? '');
            if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $from) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $to) || $from === $to) {
                throw \Illuminate\Validation\ValidationException::withMessages(['hours' => 'Give '.self::DAYS[$day].' a start and end time that differ.']);
            }
            $out[$day] = [$from, $to];
        }

        return $out;
    }
}
