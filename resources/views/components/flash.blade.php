{{-- Flash messages as toasts: success and info fade away on their own, errors stay until closed. --}}
@php
    $styles = [
        'success' => ['icon' => 'check-circle', 'ring' => 'text-emerald-600 bg-emerald-50', 'bar' => 'bg-emerald-500', 'auto' => true],
        'status' => ['icon' => 'info', 'ring' => 'text-sky-600 bg-sky-50', 'bar' => 'bg-sky-500', 'auto' => true],
        'error' => ['icon' => 'alert', 'ring' => 'text-rose-600 bg-rose-50', 'bar' => 'bg-rose-500', 'auto' => false],
    ];
    $messages = collect($styles)->filter(fn ($s, $key) => session($key));
@endphp
@if ($messages->isNotEmpty())
    <div class="pointer-events-none fixed inset-x-3 top-3 z-[60] flex flex-col items-center gap-2 sm:inset-x-auto sm:top-20 sm:right-6 sm:items-end print:hidden" aria-live="polite">
        @foreach ($messages as $key => $s)
            <div role="status" data-toast @if ($s['auto']) data-autodismiss="6000" @endif
                class="animate-toast pointer-events-auto relative flex w-full max-w-sm items-start gap-3 overflow-hidden rounded-2xl border border-slate-200/80 bg-white/95 p-3.5 pr-10 text-sm text-ink-800 shadow-[var(--shadow-lift)] backdrop-blur transition duration-300">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl {{ $s['ring'] }}"><x-icon :name="$s['icon']" class="h-5 w-5" /></span>
                <p class="pt-1 leading-snug font-medium">{{ session($key) }}</p>
                <button type="button" data-toast-close class="absolute top-2.5 right-2.5 rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Dismiss"><x-icon name="x" class="h-4 w-4" /></button>
                @if ($s['auto'])<span class="absolute inset-x-0 bottom-0 h-0.5 origin-left {{ $s['bar'] }} [animation:shrink_6s_linear_forwards]"></span>@endif
            </div>
        @endforeach
    </div>
@endif
