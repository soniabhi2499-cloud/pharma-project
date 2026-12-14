@props(['dark' => false, 'size' => 'md'])
@php($box = $size === 'lg' ? 'h-11 w-11 rounded-2xl' : 'h-9 w-9 rounded-xl')
<span {{ $attributes->class(['inline-flex items-center gap-2.5']) }}>
    <span class="relative flex {{ $box }} shrink-0 items-center justify-center bg-linear-to-br from-brand-400 via-brand-500 to-accent-600 shadow-[0_8px_20px_-8px_rgb(20_173_148/0.9)]">
        <svg viewBox="0 0 24 24" fill="none" class="h-[60%] w-[60%]" aria-hidden="true">
            <path d="M5.5 18.5c0-4.5 4-4.5 6.5-6.5s6-2.2 6-6.5" stroke="white" stroke-width="2.2" stroke-linecap="round" stroke-dasharray="2.5 3" />
            <circle cx="5.5" cy="18.5" r="2" fill="white" />
            <path d="M18 2.8a3 3 0 0 1 3 3c0 2.1-3 5-3 5s-3-2.9-3-5a3 3 0 0 1 3-3z" fill="white" />
            <circle cx="18" cy="5.8" r="1" fill="#0b8b79" />
        </svg>
    </span>
    <span @class(['font-extrabold tracking-tight', 'text-xl' => $size === 'lg', 'text-lg' => $size !== 'lg', 'text-white' => $dark, 'text-ink-900' => ! $dark])>Rx<span class="text-gradient">Route</span></span>
</span>
