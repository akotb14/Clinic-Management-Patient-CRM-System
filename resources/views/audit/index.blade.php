@extends('layouts.app')

@section('title', 'سجل التدقيق والوصول')

@section('content')
    <div class="space-y-6">
        <!-- Header -->
        <div class="bg-gradient-to-l from-white via-white to-slate-100/60 rounded-3xl p-6 sm:p-7 border border-slate-200/80 shadow-xs">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                    سجل غير قابل للتعديل
                </span>
                <span class="text-xs text-slate-500 font-medium">
                    {{ now()->locale('ar')->translatedFormat('l، d F Y') }}
                </span>
            </div>
            <h1 class="mt-2 text-2xl sm:text-3xl font-extrabold text-[#0b1c30] tracking-tight">
                سجل التدقيق والوصول
            </h1>
            <p class="mt-1 text-xs sm:text-sm text-[#64748b] max-w-3xl leading-relaxed">
                من غيّر السجل، ومتى، وبأي قيم قبله وبعده — ومن فتح الملف. تُكتب هذه السجلات مع التغيير نفسه،
                ولا يمكن تعديلها أو حذفها من أي شاشة.
            </p>
        </div>

        <!-- Filters -->
        <form method="GET" action="{{ route('audit.index') }}"
            class="bg-white rounded-2xl border border-[#e2e8f0] shadow-xs p-4 flex flex-wrap items-end gap-3">
            <label class="flex flex-col gap-1">
                <span class="text-[10px] font-bold text-slate-500">الحدث</span>
                <select name="event"
                    class="bg-white border border-[#cbd5e1] rounded-lg px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:ring-1 focus:ring-[#00685f]">
                    <option value="">كل الأحداث</option>
                    @foreach ($eventNames as $eventName)
                        <option value="{{ $eventName }}" @selected(request('event') === $eventName)>{{ $eventName }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-[10px] font-bold text-slate-500">نوع السجل</span>
                <select name="subject_type"
                    class="bg-white border border-[#cbd5e1] rounded-lg px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:ring-1 focus:ring-[#00685f]">
                    <option value="">كل السجلات</option>
                    @foreach ($subjectLabels as $subjectClass => $subjectLabel)
                        <option value="{{ $subjectClass }}" @selected(request('subject_type') === $subjectClass)>
                            {{ $subjectLabel }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-[10px] font-bold text-slate-500">المنفذ</span>
                <select name="actor_id"
                    class="bg-white border border-[#cbd5e1] rounded-lg px-2.5 py-1.5 text-xs text-slate-700 focus:outline-none focus:ring-1 focus:ring-[#00685f]">
                    <option value="">كل المستخدمين</option>
                    @foreach ($actors as $actor)
                        <option value="{{ $actor->id }}" @selected((string) request('actor_id') === (string) $actor->id)>
                            {{ $actor->name }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-[10px] font-bold text-slate-500">من</span>
                <input type="date" name="from" value="{{ request('from') }}"
                    class="bg-white border border-[#cbd5e1] rounded-lg px-2.5 py-1.5 text-xs text-slate-700 font-mono focus:outline-none focus:ring-1 focus:ring-[#00685f]" />
            </label>

            <label class="flex flex-col gap-1">
                <span class="text-[10px] font-bold text-slate-500">إلى</span>
                <input type="date" name="to" value="{{ request('to') }}"
                    class="bg-white border border-[#cbd5e1] rounded-lg px-2.5 py-1.5 text-xs text-slate-700 font-mono focus:outline-none focus:ring-1 focus:ring-[#00685f]" />
            </label>

            <button type="submit"
                class="px-4 py-2 text-xs font-bold text-white bg-[#00685f] rounded-lg hover:bg-[#00554e] transition">
                تصفية
            </button>
            <a href="{{ route('audit.index') }}"
                class="px-3 py-2 text-xs border border-slate-300 rounded-lg hover:bg-slate-50 transition">
                إعادة تعيين
            </a>
        </form>

        @error('to')
            <p class="text-[11px] font-bold text-rose-600">{{ $message }}</p>
        @enderror
        @error('subject_type')
            <p class="text-[11px] font-bold text-rose-600">{{ $message }}</p>
        @enderror

        <!-- Trail -->
        <div class="bg-white rounded-2xl border border-[#e2e8f0] shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-right border-collapse text-xs">
                    <thead class="bg-[#f8fafc] text-[#64748b] text-[11px] font-bold border-b border-[#e2e8f0]">
                        <tr>
                            <th class="py-3 px-3.5 min-w-[150px]">التوقيت</th>
                            <th class="py-3 px-3.5 min-w-[140px]">المنفذ</th>
                            <th class="py-3 px-3.5 min-w-[170px]">الحدث</th>
                            <th class="py-3 px-3.5 min-w-[140px]">السجل</th>
                            <th class="py-3 px-3.5 min-w-[260px]">التغييرات</th>
                            <th class="py-3 px-3.5 min-w-[130px]">السياق</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e2e8f0]">
                        @forelse ($events as $event)
                            <tr class="hover:bg-slate-50/70 transition align-top">
                                <td class="py-3 px-3.5 font-mono text-[11px] text-slate-600 whitespace-nowrap">
                                    {{ $event->created_at?->format('Y-m-d H:i:s') }}
                                </td>
                                <td class="py-3 px-3.5">
                                    @if ($event->actor)
                                        <span class="font-bold text-slate-800">{{ $event->actor->name }}</span>
                                    @else
                                        <span class="text-slate-400 italic">النظام</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3.5">
                                    <span class="font-mono text-[11px] text-teal-800">{{ $event->event }}</span>
                                </td>
                                <td class="py-3 px-3.5">
                                    @if ($event->subject_url)
                                        <a href="{{ $event->subject_url }}" class="font-bold text-slate-800 hover:text-[#00685f]">
                                            {{ $event->subject_label }} #{{ $event->subject_id }}
                                        </a>
                                    @else
                                        <span class="font-bold text-slate-800">{{ $event->subject_label }}
                                            #{{ $event->subject_id }}</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3.5 space-y-0.5">
                                    @forelse (array_slice($event->changedAttributes(), 0, 3) as $change)
                                        <div class="text-[10px] text-slate-500">
                                            <span class="font-mono font-bold text-slate-700">{{ $change['attribute'] }}</span>
                                            · من
                                            {{ $change['before'] === null ? '∅' : \Illuminate\Support\Str::limit((string) $change['before'], 24) }}
                                            إلى
                                            {{ $change['after'] === null ? '∅' : \Illuminate\Support\Str::limit((string) $change['after'], 24) }}
                                        </div>
                                    @empty
                                        <span class="text-[10px] text-slate-400">—</span>
                                    @endforelse

                                    @if (count($event->changedAttributes()) > 3)
                                        <div class="text-[10px] text-slate-400">
                                            +{{ count($event->changedAttributes()) - 3 }} حقل آخر
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 px-3.5 text-[10px] text-slate-400 font-mono">
                                    <div>{{ $event->ip_address ?: '—' }}</div>
                                    @if ($event->request_id)
                                        <div title="{{ $event->request_id }}">
                                            {{ substr($event->request_id, 0, 8) }}
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-slate-400">
                                    لا توجد أحداث مطابقة للتصفية الحالية.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($events->hasPages())
                <div class="p-4 border-t border-slate-100 bg-[#f8fafc]">
                    {{ $events->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection