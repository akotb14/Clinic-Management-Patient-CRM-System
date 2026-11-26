@props([
    'timeline' => [],
    'counts' => [],
])

@php
    /**
     * One chronological list of everything recorded for a patient.
     *
     * @var list<array{type: \App\Enums\TimelineEventTypeEnum, occurred_at: \Carbon\CarbonImmutable, title: string, description: string|null, status_label: string|null, status_classes: string|null, model: \Illuminate\Database\Eloquent\Model}> $timeline
     * @var array<string, int> $counts
     */
    $tones = [
        'teal' => ['dot' => 'bg-teal-600', 'chip' => 'bg-teal-50 text-teal-800 border-teal-200'],
        'amber' => ['dot' => 'bg-amber-500', 'chip' => 'bg-amber-50 text-amber-800 border-amber-200'],
        'emerald' => ['dot' => 'bg-emerald-600', 'chip' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
        'rose' => ['dot' => 'bg-rose-600', 'chip' => 'bg-rose-50 text-rose-800 border-rose-200'],
    ];

    $shown = count($timeline);
    $total = array_sum($counts);
@endphp

<div class="bg-white rounded-xl border border-[#e2e8f0] shadow-xs overflow-hidden">
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
        <div>
            <h2 class="font-bold text-sm text-[#0b1c30]">الخط الزمني للعلاقة العلاجية (Patient 360)</h2>
            <p class="text-[11px] text-[#64748b] mt-0.5">
                الزيارات والمتابعات والاستبيانات والشكاوى لهذا المريض في خط زمني واحد.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            @foreach ($counts as $typeValue => $count)
                @php $countType = \App\Enums\TimelineEventTypeEnum::from($typeValue); @endphp
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $tones[$countType->tone()]['chip'] }}">
                    {{ $countType->icon() }} {{ $countType->pluralLabel() }}: {{ $count }}
                </span>
            @endforeach
        </div>
    </div>

    @if ($shown === 0)
        <div class="px-6 py-10 text-center text-xs text-slate-400">
            لا توجد أحداث مسجلة لهذا المريض بعد.
        </div>
    @else
        <ol class="px-6 pt-5 pb-1">
            @foreach ($timeline as $entry)
                @php
                    $tone = $tones[$entry['type']->tone()];
                @endphp
                <li class="grid grid-cols-[12px_1fr] gap-3">
                    {{-- The rail: one dot per event, joined by a line down the start edge. --}}
                    <div class="flex flex-col items-center pt-1.5">
                        <span class="h-3 w-3 shrink-0 rounded-full {{ $tone['dot'] }}"></span>
                        <span class="mt-1 w-px flex-1 bg-slate-200"></span>
                    </div>

                    <div class="min-w-0 pb-5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1 rounded-lg border px-2 py-0.5 text-[10px] font-bold {{ $tone['chip'] }}">
                                {{ $entry['type']->icon() }} {{ $entry['type']->label() }}
                            </span>
                            <span class="font-mono text-[10px] text-slate-400">
                                {{ $entry['occurred_at']->format('Y-m-d H:i') }}
                            </span>
                            @if ($entry['status_label'])
                                <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold {{ $entry['status_classes'] }}">
                                    {{ $entry['status_label'] }}
                                </span>
                            @endif
                        </div>

                        <div class="mt-1 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-800">{{ $entry['title'] }}</p>
                                @if ($entry['description'])
                                    <p class="mt-0.5 text-[11px] text-slate-500 line-clamp-2">{{ $entry['description'] }}</p>
                                @endif
                            </div>

                            @can('view', $entry['model'])
                                <a href="{{ route($entry['type']->routeName(), $entry['model']) }}"
                                    title="فتح {{ $entry['type']->label() }}"
                                    class="shrink-0 rounded-lg border border-slate-200 px-2 py-1 text-[10px] font-bold text-teal-800 transition hover:bg-teal-50">
                                    فتح
                                </a>
                            @endcan
                        </div>
                    </div>
                </li>
            @endforeach
        </ol>

        @if ($total > $shown)
            <div class="border-t border-slate-100 bg-[#f8fafc] px-6 py-3 text-[11px] text-slate-500">
                يُعرض آخر {{ $shown }} حدثًا من إجمالي {{ $total }}. السجلات الكاملة متاحة من قوائم الزيارات
                والمتابعات والاستبيانات والشكاوى.
            </div>
        @endif
    @endif
</div>