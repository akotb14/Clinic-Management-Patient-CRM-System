@props(['metric'])

@php
    /**
     * How a period-over-period comparison is drawn.
     *
     * The colour reports whether the movement is good for this metric; the arrow
     * reports which way the figure went. They are deliberately independent:
     * complaints rising draws an upward arrow in the warning colour.
     *
     * @var \App\Metrics\Metric $metric
     */
    $improvement = $metric->isImprovement();

    $tone = match ($improvement) {
        true => 'text-emerald-700 bg-emerald-50',
        false => 'text-rose-700 bg-rose-50',
        null => 'text-slate-600 bg-slate-100',
    };
@endphp

@if ($metric->hasComparison())
    <span class="inline-flex shrink-0 items-center gap-0.5 rounded-full px-2 py-0.5 text-[10px] font-bold {{ $tone }}"
        title="{{ $metric->label }} — مقارنة بالفترة السابقة ({{ $metric->formattedPrevious() }})">
        <span>{{ $metric->arrow() }}</span>
        <span>{{ $metric->trendLabel() }}</span>
    </span>
@endif
