<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;

/** Reports count by the seller's day, not by the UTC day the times are stored in. */
final class Days
{
    public const ZONE = 'Asia/Kolkata';

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONE)->startOfDay();
    }

    /** The day of a stored time as YYYY-MM-DD, for PostgreSQL and SQLite. India has one offset all year. */
    public static function sql(Connection $db, string $column): string
    {
        $minutes = CarbonImmutable::now(self::ZONE)->offsetMinutes;

        return $db->getDriverName() === 'sqlite' ? "date({$column}, '+{$minutes} minutes')" : "to_char({$column} + interval '{$minutes} minutes', 'YYYY-MM-DD')";
    }
}
