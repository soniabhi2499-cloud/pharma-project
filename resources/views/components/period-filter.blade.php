@props(['period', 'action' => null])
@php($p = $period)
{{-- Every submit button carries "period", so presets, the custom range and extra filters never clash. --}}
<form method="GET" action="{{ $action ?? url()->current() }}" {{ $attributes->class(['card card-body mb-5 space-y-3 print:hidden']) }}>
    <button type="submit" name="period" value="{{ $p->key }}" class="hidden" tabindex="-1" aria-hidden="true"></button>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="scroll-x" data-period-chips role="group" aria-label="Period">
            @foreach (App\Support\Period::PRESETS as $key => $label)
                @if ($key === 'custom')
                    <button type="button" data-period-custom-toggle @class(['chip', 'chip-active' => $p->key === 'custom'])><x-icon name="calendar" class="h-4 w-4" /> Custom</button>
                @else
                    <button type="submit" name="period" value="{{ $key }}" @class(['chip', 'chip-active' => $p->key === $key])>{{ $label }}</button>
                @endif
            @endforeach
        </div>
        <p class="flex items-center gap-1.5 text-sm font-medium text-slate-500"><x-icon name="clock" class="h-4 w-4" /> {{ $p->label() }}</p>
    </div>
    <div data-period-custom @class(['animate-pop flex flex-wrap items-end gap-3 border-t border-slate-100 pt-3', 'hidden' => $p->key !== 'custom' && ! $errors->hasAny(['from', 'to'])])>
        <div class="w-full sm:w-44"><x-input name="from" type="date" label="From" :value="$p->fromDate()" /></div>
        <div class="w-full sm:w-44"><x-input name="to" type="date" label="To" :value="$p->toDate()" /></div>
        <button type="submit" name="period" value="custom" data-period-apply class="btn btn-primary w-full sm:w-auto">Apply range</button>
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-end gap-3 border-t border-slate-100 pt-3 [&>div]:w-full sm:[&>div]:w-auto">
            {{ $slot }}
            <button type="submit" name="period" value="{{ $p->key }}" class="btn btn-secondary w-full sm:w-auto"><x-icon name="filter" class="h-4 w-4" /> Apply filters</button>
        </div>
    @endif
</form>
