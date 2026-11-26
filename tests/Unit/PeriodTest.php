<?php

use App\Metrics\Period;
use Carbon\CarbonImmutable;

/*
|--------------------------------------------------------------------------
| The reporting window
|--------------------------------------------------------------------------
|
| A period decides which records a dashboard figure counts, and the comparison
| window decides what that figure is compared with. Both are pure date
| arithmetic, so they are asserted without touching the database.
|
*/

it('covers both ends of the window in full', function () {
    $period = Period::between(
        CarbonImmutable::parse('2026-06-01'),
        CarbonImmutable::parse('2026-06-30'),
    );

    expect($period->from->format('Y-m-d H:i:s.u'))->toBe('2026-06-01 00:00:00.000000');
    expect($period->to->format('Y-m-d H:i:s.u'))->toBe('2026-06-30 23:59:59.999999');
});

it('counts both ends when measuring the length', function () {
    $period = Period::between(
        CarbonImmutable::parse('2026-06-01'),
        CarbonImmutable::parse('2026-06-30'),
    );

    expect($period->lengthInDays())->toBe(30);
});

it('treats a single day as a one-day window', function () {
    $period = Period::between(
        CarbonImmutable::parse('2026-06-10'),
        CarbonImmutable::parse('2026-06-10'),
    );

    expect($period->lengthInDays())->toBe(1);
    expect($period->previous()->from->format('Y-m-d'))->toBe('2026-06-09');
    expect($period->previous()->to->format('Y-m-d'))->toBe('2026-06-09');
});

it('takes the comparison window as the same number of days immediately before', function () {
    $period = Period::between(
        CarbonImmutable::parse('2026-06-01'),
        CarbonImmutable::parse('2026-06-30'),
    );

    expect($period->previous()->from->format('Y-m-d'))->toBe('2026-05-02');
    expect($period->previous()->to->format('Y-m-d'))->toBe('2026-05-31');
    expect($period->previous()->lengthInDays())->toBe(30);
});

it('compares a part-month window against the same number of days, not a whole month', function () {
    // On the 10th of the month the window is ten days long, so ten days of work
    // are compared with ten days of work — never with a full previous month.
    $period = Period::forPreset(
        Period::THIS_MONTH,
        now: CarbonImmutable::parse('2026-06-10 15:30:00'),
    );

    expect($period->lengthInDays())->toBe(10);
    expect($period->previous()->from->format('Y-m-d'))->toBe('2026-05-22');
    expect($period->previous()->to->format('Y-m-d'))->toBe('2026-05-31');
});

it('builds the previous calendar month for the last month preset', function () {
    $period = Period::forPreset(
        Period::LAST_MONTH,
        now: CarbonImmutable::parse('2026-03-31'),
    );

    // March has a 31st and February does not, so the month is taken without
    // overflowing into March.
    expect($period->from->format('Y-m-d'))->toBe('2026-02-01');
    expect($period->to->format('Y-m-d'))->toBe('2026-02-28');
});

it('includes today in the last thirty days', function () {
    $period = Period::forPreset(
        Period::LAST_30_DAYS,
        now: CarbonImmutable::parse('2026-06-10 09:00:00'),
    );

    expect($period->from->format('Y-m-d'))->toBe('2026-05-12');
    expect($period->to->format('Y-m-d'))->toBe('2026-06-10');
    expect($period->lengthInDays())->toBe(30);
});

it('has no window at all for all time', function () {
    expect(Period::forPreset(Period::ALL))->toBeNull();
});

it('has no window for a custom preset without both dates', function () {
    expect(Period::forPreset(Period::CUSTOM))->toBeNull();
    expect(Period::forPreset(Period::CUSTOM, CarbonImmutable::parse('2026-06-01')))->toBeNull();
});

it('represents a custom range when both dates are given', function () {
    $period = Period::forPreset(
        Period::CUSTOM,
        CarbonImmutable::parse('2026-06-01'),
        CarbonImmutable::parse('2026-06-15'),
    );

    expect($period->preset)->toBe(Period::CUSTOM);
    expect($period->lengthInDays())->toBe(15);
});

it('does not give the comparison window the preset of the window it compares', function () {
    $period = Period::forPreset(
        Period::THIS_MONTH,
        now: CarbonImmutable::parse('2026-06-10'),
    );

    expect($period->preset)->toBe(Period::THIS_MONTH);
    expect($period->previous()->preset)->toBe(Period::CUSTOM);
});

it('names the window in arabic', function () {
    $label = Period::between(
        CarbonImmutable::parse('2026-06-01'),
        CarbonImmutable::parse('2026-06-30'),
    )->label();

    expect($label)->toContain('2026');
    expect($label)->toContain('01');
    expect($label)->toContain('30');
    expect($label)->not->toContain('June');
});

it('offers the all-time option first among its presets', function () {
    expect(array_key_first(Period::presets()))->toBe(Period::ALL);
});
