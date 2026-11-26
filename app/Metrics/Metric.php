<?php

namespace App\Metrics;

use App\Enums\MetricUnitEnum;

/**
 * One dashboard figure, together with the same figure over the comparison window.
 *
 * This is the only place a period-over-period comparison is defined. The
 * difference, the percentage change, whether the movement is good news and how
 * the comparison is written in Arabic are all decided here, so two cards cannot
 * end up describing the same movement in two different ways.
 *
 * `previous` is null when there is nothing to compare against — no period is
 * selected, so the dashboard is showing all time. Such a metric renders its value
 * with no trend at all, which is not the same as a trend of zero.
 */
final readonly class Metric
{
    public function __construct(
        public string $key,
        public string $label,
        public int|float $value,
        public MetricUnitEnum $unit,
        public bool $higherIsBetter = true,
        public int|float|null $previous = null,
    ) {}

    public function hasComparison(): bool
    {
        return $this->previous !== null;
    }

    /**
     * The movement between the two windows, rounded to the precision of the unit.
     */
    public function delta(): int|float|null
    {
        if ($this->previous === null) {
            return null;
        }

        $delta = round(
            (float) $this->value - (float) $this->previous,
            $this->unit->precision()
        );

        return $this->unit->precision() === 0 ? (int) $delta : $delta;
    }

    /**
     * The movement as a percentage of the previous figure.
     *
     * Null when the previous figure is zero. There is no percentage change from
     * nothing, and producing one would be inventing a number.
     */
    public function deltaPercent(): ?float
    {
        if ($this->previous === null || (float) $this->previous === 0.0) {
            return null;
        }

        return round(
            (((float) $this->value - (float) $this->previous) / (float) $this->previous) * 100,
            1
        );
    }

    /**
     * Whether the movement is good news, given which direction is good for this
     * metric. Null when there is nothing to compare with, or when nothing moved.
     */
    public function isImprovement(): ?bool
    {
        $delta = $this->delta();

        if ($delta === null || (float) $delta === 0.0) {
            return null;
        }

        return $delta > 0 ? $this->higherIsBetter : ! $this->higherIsBetter;
    }

    public function formattedValue(): string
    {
        return $this->unit->format($this->value);
    }

    public function formattedPrevious(): ?string
    {
        return $this->previous === null ? null : $this->unit->format($this->previous);
    }

    /**
     * The arrow the comparison is drawn with: the direction the figure moved,
     * never whether that direction is good. A rise in complaints is still a rise,
     * and an arrow that pointed down to mean "better" would be unreadable.
     */
    public function arrow(): string
    {
        $delta = $this->delta();

        if ($delta === null) {
            return '';
        }

        return match (true) {
            (float) $delta > 0.0 => '↑',
            (float) $delta < 0.0 => '↓',
            default => '•',
        };
    }

    /**
     * The comparison as it is written on the card, or null when there is none.
     *
     * A count moves by a count and a rate moves by points. A count also carries
     * its percentage change, because "+18" says nothing until it is read against
     * the number it grew from, while "+4.2 نقطة مئوية" is already absolute.
     */
    public function trendLabel(): ?string
    {
        $delta = $this->delta();

        if ($delta === null) {
            return null;
        }

        if ((float) $delta === 0.0) {
            return 'بلا تغيير';
        }

        $sign = $delta > 0 ? '+' : '-';
        $magnitude = $this->unit->formatDelta($delta);
        $percent = $this->deltaPercent();

        if ($this->unit !== MetricUnitEnum::COUNT || $percent === null) {
            return $sign.$magnitude;
        }

        return $sign.$magnitude.' ('.$sign.number_format(abs($percent), 1).'%)';
    }
}
