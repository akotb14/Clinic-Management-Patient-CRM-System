<?php

use App\Enums\MetricUnitEnum;
use App\Metrics\Metric;

/*
|--------------------------------------------------------------------------
| How a movement between two windows is reported
|--------------------------------------------------------------------------
|
| Every trend on the dashboard is drawn from these, so the definitions that
| matter — which direction is good, what a point of change means, and what
| happens when there is nothing to compare against — are asserted once here
| instead of on each card.
|
*/

it('reports no comparison when there is no previous window', function () {
    $metric = new Metric('visits', 'الزيارات', 120, MetricUnitEnum::COUNT);

    expect($metric->hasComparison())->toBeFalse();
    expect($metric->delta())->toBeNull();
    expect($metric->deltaPercent())->toBeNull();
    expect($metric->isImprovement())->toBeNull();
    expect($metric->trendLabel())->toBeNull();
    expect($metric->arrow())->toBe('');
    expect($metric->formattedPrevious())->toBeNull();
});

it('measures a count by both its change and its percentage', function () {
    $metric = new Metric('visits', 'الزيارات', 120, MetricUnitEnum::COUNT, true, 100);

    expect($metric->delta())->toBe(20);
    expect($metric->deltaPercent())->toBe(20.0);
    expect($metric->isImprovement())->toBeTrue();
    expect($metric->arrow())->toBe('↑');
    expect($metric->trendLabel())->toBe('+20 (+20.0%)');
});

it('reports a fall in a count as a decline', function () {
    $metric = new Metric('visits', 'الزيارات', 80, MetricUnitEnum::COUNT, true, 100);

    expect($metric->delta())->toBe(-20);
    expect($metric->isImprovement())->toBeFalse();
    expect($metric->arrow())->toBe('↓');
    expect($metric->trendLabel())->toBe('-20 (-20.0%)');
});

it('reports a rise in complaints as worse while still drawing an upward arrow', function () {
    // The arrow reports the direction; the colour reports whether it is good.
    // A metric whose higher value is worse must not point the reader the other way.
    $metric = new Metric('complaintsRaised', 'الشكاوى', 120, MetricUnitEnum::COUNT, false, 100);

    expect($metric->arrow())->toBe('↑');
    expect($metric->isImprovement())->toBeFalse();
});

it('measures a percentage in points, not as a percentage of a percentage', function () {
    $metric = new Metric('completionRate', 'نسبة الإتمام', 75.0, MetricUnitEnum::PERCENT, true, 70.0);

    expect($metric->delta())->toBe(5.0);
    expect($metric->trendLabel())->toBe('+5.0 نقطة مئوية');
});

it('measures an average in points with one decimal', function () {
    $metric = new Metric('patientSatisfaction', 'الرضا', 4.3, MetricUnitEnum::AVERAGE, true, 4.1);

    expect($metric->trendLabel())->toBe('+0.2 نقطة');
});

it('rounds a difference to the precision of its unit', function () {
    $metric = new Metric('patientSatisfaction', 'الرضا', 4.26, MetricUnitEnum::STARS, true, 4.0);

    expect($metric->delta())->toBe(0.3);
});

it('reports no percentage change from a previous value of zero', function () {
    $metric = new Metric('visits', 'الزيارات', 5, MetricUnitEnum::COUNT, true, 0);

    expect($metric->deltaPercent())->toBeNull();
    expect($metric->trendLabel())->toBe('+5');
});

it('reports an unchanged figure as no movement', function () {
    $metric = new Metric('visits', 'الزيارات', 100, MetricUnitEnum::COUNT, true, 100);

    expect($metric->delta())->toBe(0);
    expect($metric->isImprovement())->toBeNull();
    expect($metric->arrow())->toBe('•');
    expect($metric->trendLabel())->toBe('بلا تغيير');
});

it('formats each unit the way the dashboard displays it', function () {
    expect((new Metric('a', 'أ', 1284, MetricUnitEnum::COUNT))->formattedValue())->toBe('1,284');
    expect((new Metric('b', 'ب', 66.7, MetricUnitEnum::PERCENT))->formattedValue())->toBe('66.7%');
    expect((new Metric('c', 'ج', 4.25, MetricUnitEnum::AVERAGE))->formattedValue())->toBe('4.3');
    expect((new Metric('d', 'د', 4.3, MetricUnitEnum::STARS))->formattedValue())->toBe('4.3 ★');
});
