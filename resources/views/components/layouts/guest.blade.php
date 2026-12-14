@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-700 antialiased">
    <x-flash />
    <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        {{-- Brand panel: an animated route across a dotted map. --}}
        <section class="relative hidden overflow-hidden bg-ink-950 p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div aria-hidden="true" class="bg-grid-light absolute inset-0 opacity-60"></div>
            <div aria-hidden="true" class="absolute -top-40 -left-32 h-[28rem] w-[28rem] rounded-full bg-brand-500/25 blur-3xl"></div>
            <div aria-hidden="true" class="absolute -right-24 -bottom-40 h-[26rem] w-[26rem] rounded-full bg-accent-500/20 blur-3xl"></div>

            <x-brand dark size="lg" class="relative" />

            <div class="relative">
                <svg viewBox="0 0 420 220" fill="none" class="mb-10 w-full max-w-md" aria-hidden="true">
                    <path d="M20 190 C 90 190, 90 120, 160 120 S 240 60, 300 70 S 380 40, 400 20" stroke="url(#route)" stroke-width="3" stroke-linecap="round" stroke-dasharray="8 12" class="animate-dash" />
                    <defs><linearGradient id="route" x1="0" x2="1"><stop stop-color="#34c8ad" /><stop offset="1" stop-color="#38bdf8" /></linearGradient></defs>
                    @foreach ([[20, 190, 'Doctor'], [160, 120, 'Chemist'], [300, 70, 'Stockist']] as $i => [$x, $y, $label])
                        <g class="animate-float" style="animation-delay: {{ $i * 0.8 }}s">
                            <circle cx="{{ $x }}" cy="{{ $y }}" r="9" fill="#0f172a" stroke="#34c8ad" stroke-width="3" />
                            <rect x="{{ $x - 34 }}" y="{{ $y - 42 }}" width="68" height="24" rx="12" fill="white" fill-opacity="0.08" stroke="white" stroke-opacity="0.15" />
                            <text x="{{ $x }}" y="{{ $y - 26 }}" text-anchor="middle" fill="white" font-size="11" font-weight="600" font-family="inherit">{{ $label }}</text>
                        </g>
                    @endforeach
                    <g class="animate-float" style="animation-delay: 2.4s">
                        <path d="M400 4a12 12 0 0 1 12 12c0 8.5-12 20-12 20s-12-11.5-12-20a12 12 0 0 1 12-12z" fill="#38bdf8" />
                        <circle cx="400" cy="16" r="4" fill="#0f172a" />
                    </g>
                </svg>
                <h2 class="max-w-md text-4xl leading-tight font-extrabold tracking-tight">Every call, order and rupee — <span class="text-gradient">on one route.</span></h2>
                <p class="mt-4 max-w-md text-base text-slate-300">Plan your beat, log visits, book orders, track dispatches and collect dues. Built for pharma field teams.</p>
            </div>

            <div class="relative flex flex-wrap gap-2 text-xs font-medium text-slate-300">
                @foreach (['Daily call reports', 'Orders & dispatch', 'Collections & ageing', 'Targets & expenses'] as $f)
                    <span class="rounded-full bg-white/[0.06] px-3 py-1.5 ring-1 ring-white/10">{{ $f }}</span>
                @endforeach
            </div>
        </section>

        <main class="relative flex items-center justify-center px-5 py-10 sm:px-8">
            <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 h-72 bg-[radial-gradient(60%_70%_at_50%_0%,rgb(20_173_148/0.14),transparent_70%)] lg:hidden"></div>
            <div class="animate-rise relative w-full max-w-[25rem]">
                <div class="mb-8 lg:hidden"><x-brand size="lg" /></div>
                {{ $slot }}
                <p class="mt-10 text-xs text-slate-400">© {{ now()->year }} {{ config('app.name') }} · Pharma sales &amp; marketing CRM</p>
            </div>
        </main>
    </div>
</body>
</html>
