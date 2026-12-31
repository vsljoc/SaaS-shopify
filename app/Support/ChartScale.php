<?php

declare(strict_types=1);

namespace App\Support;

/** The end of a chart's scale: a round number at or above the highest value, whose half is round too. */
final class ChartScale
{
    /** @param int $unit the smallest step that makes sense: 100 for money in paise, 1 for pieces */
    public static function top(int $highest, int $unit = 1): int
    {
        // Half of it is a line of the chart too, so it is never less than two units.
        $highest = max(2, (int) ceil($highest / $unit));
        $power = 10 ** (int) floor(log10($highest));
        foreach ([1, 2, 4, 6, 8, 10] as $step) {
            if ($step * $power >= $highest) {
                return max(2, $step * $power) * $unit;
            }
        }

        return 10 * $power * $unit;
    }
}
