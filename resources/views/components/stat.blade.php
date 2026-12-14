@props(['label', 'value', 'hint' => null, 'icon' => 'chart', 'tone' => 'brand', 'href' => null, 'valueClass' => 'text-ink-900', 'progress' => null])
@php
    $tones = [
        'brand' => ['bg-brand-50 text-brand-600', 'bg-brand-400'],
        'sky' => ['bg-sky-50 text-sky-600', 'bg-sky-400'],
        'emerald' => ['bg-emerald-50 text-emerald-600', 'bg-emerald-400'],
        'amber' => ['bg-amber-50 text-amber-600', 'bg-amber-400'],
        'rose' => ['bg-rose-50 text-rose-600', 'bg-rose-400'],
        'violet' => ['bg-violet-50 text-violet-600', 'bg-violet-400'],
        'slate' => ['bg-slate-100 text-slate-600', 'bg-slate-400'],
    ];
    [$chip, $glow] = $tones[$tone] ?? $tones['brand'];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['card group relative block min-w-0 overflow-hidden p-3.5 sm:p-5']) }}>
    <span aria-hidden="true" class="pointer-events-none absolute -top-10 -right-10 h-28 w-28 rounded-full {{ $glow }} opacity-[0.08] blur-2xl transition duration-500 group-hover:scale-150 group-hover:opacity-[0.16]"></span>
    <div class="relative flex items-start justify-between gap-3">
        <p class="text-xs leading-snug font-semibold text-slate-500 sm:text-[0.8125rem]">{{ $label }}</p>
        <span class="icon-chip h-8 w-8 sm:h-9 sm:w-9 {{ $chip }} transition duration-300 group-hover:scale-110 group-hover:-rotate-6"><x-icon :name="$icon" class="h-[18px] w-[18px]" /></span>
    </div>
    <p class="relative mt-1 truncate text-xl font-extrabold tracking-tight tabular-nums sm:text-[1.65rem] {{ $valueClass }}" data-countup>{{ $value }}</p>
    @if ($progress !== null)
        <div class="progress relative mt-3"><span @class(['bg-emerald-500' => $progress >= 100, 'bg-amber-500' => $progress >= 70 && $progress < 100, 'bg-rose-500' => $progress < 70]) style="width: {{ min(100, max(0, (float) $progress)) }}%"></span></div>
    @endif
    @if ($hint)
        <p class="relative mt-1.5 line-clamp-2 text-[0.6875rem] leading-relaxed text-slate-500 sm:text-xs">{{ $hint }}</p>
    @endif
    {{ $slot }}
</{{ $tag }}>
