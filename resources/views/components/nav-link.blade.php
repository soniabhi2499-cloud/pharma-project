@props(['href', 'active' => false, 'icon'])
<a href="{{ $href }}" @class([
    'group relative flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm font-medium transition duration-200',
    'bg-white/[0.07] text-white' => $active,
    'text-slate-400 hover:bg-white/[0.04] hover:text-white' => ! $active,
]) @if ($active) aria-current="page" @endif>
    @if ($active)<span class="absolute top-2 bottom-2 -left-3 w-1 rounded-r-full bg-linear-to-b from-brand-300 to-accent-400"></span>@endif
    <span @class([
        'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg transition duration-200',
        'bg-linear-to-br from-brand-400 to-brand-600 text-white shadow-[0_6px_16px_-6px_rgb(20_173_148/0.8)]' => $active,
        'bg-white/[0.04] text-slate-400 group-hover:bg-white/[0.08] group-hover:text-brand-300' => ! $active,
    ])><x-icon :name="$icon" class="h-[18px] w-[18px]" /></span>
    <span class="truncate">{{ $slot }}</span>
</a>
