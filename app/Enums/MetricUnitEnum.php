<?php

namespace App\Enums;

/**
 * What a dashboard figure is measured in.
 *
 * The unit owns two decisions that a view would otherwise make differently on
 * every card: how many decimals a figure carries, and how a difference between
 * two figures is written. A difference between two counts is a count, but a
 * difference between two percentages is a number of percentage points, not a
 * percentage — printing the second as the first is the most common way a
 * report is read as good news when nothing improved.
 */
enum MetricUnitEnum: string
{
    case COUNT = 'count';
    case PERCENT = 'percent';
    case AVERAGE = 'average';
    case STARS = 'stars';

    /**
     * The number of decimals a figure in this unit is displayed with.
     */
    public function precision(): int
    {
        return $this === self::COUNT ? 0 : 1;
    }

    /**
     * A figure in this unit, as the dashboard displays it.
     */
    public function format(int|float $value): string
    {
        return match ($this) {
            self::COUNT => number_format((float) $value),
            self::PERCENT => number_format((float) $value, 1).'%',
            self::AVERAGE => number_format((float) $value, 1),
            self::STARS => number_format((float) $value, 1).' ★',
        };
    }

    /**
     * The difference between two figures in this unit, without a sign.
     */
    public function formatDelta(int|float $delta): string
    {
        return match ($this) {
            self::COUNT => number_format(abs((float) $delta)),
            self::PERCENT => number_format(abs((float) $delta), 1).' نقطة مئوية',
            self::AVERAGE, self::STARS => number_format(abs((float) $delta), 1).' نقطة',
        };
    }
}
