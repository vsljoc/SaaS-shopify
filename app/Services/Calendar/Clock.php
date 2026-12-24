<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Time zone helpers. Instants are UTC Unix seconds. Working hours are wall-clock times,
 * converted per date, so 09:00 in London is a different UTC time in winter and summer.
 */
final class Clock
{
    public const MINUTE = 60;

    public const DAY_KEYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    /** @var array<string, DateTimeZone> */
    private static array $zones = [];

    /** @var array<string, int> */
    private static array $utc = [];

    public static function zone(string $tz): DateTimeZone
    {
        return self::$zones[$tz] ??= new DateTimeZone($tz);
    }

    /** Old names browsers still report (ICU keeps them) → today's names. */
    private const LEGACY = [
        'Asia/Calcutta' => 'Asia/Kolkata', 'Asia/Saigon' => 'Asia/Ho_Chi_Minh', 'Asia/Katmandu' => 'Asia/Kathmandu',
        'Asia/Rangoon' => 'Asia/Yangon', 'Asia/Dacca' => 'Asia/Dhaka', 'Asia/Thimbu' => 'Asia/Thimphu',
        'Asia/Ulan_Bator' => 'Asia/Ulaanbaatar', 'Europe/Kiev' => 'Europe/Kyiv', 'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
        'America/Godthab' => 'America/Nuuk', 'Atlantic/Faeroe' => 'Atlantic/Faroe', 'Pacific/Truk' => 'Pacific/Chuuk',
        'Pacific/Ponape' => 'Pacific/Pohnpei', 'Pacific/Enderbury' => 'Pacific/Kanton', 'Africa/Asmera' => 'Africa/Asmara',
    ];

    public static function isValidZone(string $tz): bool
    {
        return in_array($tz, DateTimeZone::listIdentifiers(), true) || in_array($tz, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    }

    /** A valid zone under its current name where one is known; null when not a zone at all. */
    public static function canonicalZone(?string $tz): ?string
    {
        if ($tz === null || ! self::isValidZone($tz)) {
            return null;
        }

        return self::LEGACY[$tz] ?? $tz;
    }

    /** '2027-01-05' + '09:00' in a zone → UTC seconds. '24:00' is the end of that day. */
    public static function zonedToUtc(string $date, string $time, string $tz): int
    {
        $key = $date.'|'.$time.'|'.$tz;
        if (isset(self::$utc[$key])) {
            return self::$utc[$key];
        }
        if (count(self::$utc) > 20000) {
            self::$utc = [];
        }
        [$day, $clock] = $time === '24:00' ? [self::addDays($date, 1), '00:00'] : [$date, $time];

        return self::$utc[$key] = (new DateTimeImmutable($day.' '.$clock, self::zone($tz)))->getTimestamp();
    }

    /** The local calendar date of an instant in a zone. */
    public static function localDate(int $ts, string $tz): string
    {
        return (new DateTimeImmutable('@'.$ts))->setTimezone(self::zone($tz))->format('Y-m-d');
    }

    public static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date.' 00:00', self::zone('UTC')))->modify(($days >= 0 ? '+' : '').$days.' day')->format('Y-m-d');
    }

    public static function weekday(string $date): string
    {
        return self::DAY_KEYS[(int) (new DateTimeImmutable($date.' 00:00', self::zone('UTC')))->format('w')];
    }

    /** Monday of the week that holds the date. */
    public static function weekStart(string $date): string
    {
        $day = (int) (new DateTimeImmutable($date.' 00:00', self::zone('UTC')))->format('w');

        return self::addDays($date, -(($day + 6) % 7));
    }

    public static function toTs(int|string|\DateTimeInterface $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return $value instanceof \DateTimeInterface ? $value->getTimestamp() : (new DateTimeImmutable($value))->getTimestamp();
    }

    public static function iso(int $ts): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $ts);
    }
}
