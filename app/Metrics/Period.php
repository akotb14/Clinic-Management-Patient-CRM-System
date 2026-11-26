<?php

namespace App\Metrics;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The closed window a dashboard figure is measured between.
 *
 * Both ends are inclusive and normalised to whole days: `from` starts at the
 * beginning of its day and `to` ends at the end of its, so a visit recorded at
 * 14:00 on the last day of the window is inside it.
 *
 * A `Period` always describes a real window. "All time" is therefore the absence
 * of a period — a null where a `Period` is accepted — rather than an instance
 * stretching back to the first record, because a window that has no end cannot
 * be compared with the window before it.
 *
 * ## The comparison window
 *
 * `previous()` returns the window of the same length in days that ends the day
 * before this one starts. The alternative — comparing a part-month against the
 * whole previous calendar month — flatters or damages every figure for reasons
 * that have nothing to do with the clinic: on the 3rd of a month, three days of
 * work would be measured against thirty-one. Equal length keeps the comparison
 * honest, and the dashboard names the window it used so the number is not read
 * as "last month".
 */
final readonly class Period
{
    /**
     * The preset names the period control sends in the query string.
     */
    public const ALL = 'all';

    public const THIS_MONTH = 'this_month';

    public const LAST_MONTH = 'last_month';

    public const LAST_30_DAYS = 'last_30_days';

    public const CUSTOM = 'custom';

    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $preset = self::CUSTOM,
    ) {}

    /**
     * The presets the period control offers, in display order.
     *
     * @return array<string, string>
     */
    public static function presets(): array
    {
        return [
            self::ALL => 'كل الفترات',
            self::THIS_MONTH => 'هذا الشهر',
            self::LAST_MONTH => 'الشهر الماضي',
            self::LAST_30_DAYS => 'آخر 30 يومًا',
            self::CUSTOM => 'فترة مخصصة',
        ];
    }

    /**
     * The window a preset stands for, or null for all time.
     *
     * The current moment is a parameter rather than a call to `now()` so the
     * window a preset produces can be asserted in a test instead of inferred.
     */
    public static function forPreset(
        string $preset,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): ?self {
        $now = $now === null
            ? CarbonImmutable::now()
            : CarbonImmutable::instance($now);

        return match ($preset) {
            self::THIS_MONTH => self::between($now->startOfMonth(), $now, $preset),

            self::LAST_MONTH => self::between(
                $now->subMonthNoOverflow()->startOfMonth(),
                $now->subMonthNoOverflow()->endOfMonth(),
                $preset,
            ),

            self::LAST_30_DAYS => self::between($now->subDays(29), $now, $preset),

            self::CUSTOM => $from !== null && $to !== null
                ? self::between($from, $to, $preset)
                : null,

            default => null,
        };
    }

    /**
     * A window covering both days in full.
     */
    public static function between(
        CarbonInterface $from,
        CarbonInterface $to,
        string $preset = self::CUSTOM,
    ): self {
        return new self(
            CarbonImmutable::instance($from)->startOfDay(),
            CarbonImmutable::instance($to)->endOfDay(),
            $preset,
        );
    }

    /**
     * The window immediately before this one, of the same length in days.
     *
     * The comparison window carries no preset: it is not "this month" or "last
     * month", it is the window this period is measured against, and naming it
     * after the preset would say otherwise.
     */
    public function previous(): self
    {
        $previousTo = $this->from->subDay()->endOfDay();

        return new self(
            $previousTo->subDays($this->lengthInDays() - 1)->startOfDay(),
            $previousTo,
        );
    }

    /**
     * How many days the window covers, counting both ends.
     */
    public function lengthInDays(): int
    {
        return (int) abs(
            $this->from->startOfDay()->diffInDays($this->to->startOfDay())
        ) + 1;
    }

    /**
     * The window in Arabic, for the heading that names it.
     */
    public function label(): string
    {
        return 'من '.$this->from->locale('ar')->translatedFormat('d F Y')
            .' إلى '.$this->to->locale('ar')->translatedFormat('d F Y');
    }
}
