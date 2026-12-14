@php
    use App\Services\Targets\Achievement;
    use App\Support\Money;
    $prev = $month->copy()->subMonthNoOverflow();
    $next = $month->copy()->addMonthNoOverflow();
    $isPast = $month->copy()->endOfMonth()->lt(today());
    $bar = function ($pct) {
        if ($pct === null) return '';
        $tone = $pct >= 100 ? 'bg-emerald-500' : ($pct >= 70 ? 'bg-amber-500' : 'bg-red-500');
        return '<div class="progress mt-1"><span class="'.$tone.'" style="width:'.min(100, $pct).'%"></span></div>';
    };
@endphp
<x-layouts.app title="Targets">
    <x-page-header title="Targets" :subtitle="'Monthly targets and achievement '.($isPast ? 'for the month' : 'so far').'. Orders count by who booked them, collections by who recorded them.'">
        <a href="{{ route('reports.show', ['report' => 'targets', 'period' => 'custom', 'from' => $month->toDateString(), 'to' => $month->copy()->endOfMonth()->toDateString()]) }}" class="btn btn-secondary"><x-icon name="chart" class="h-4 w-4" /> Report</a>
        <a href="{{ route('targets.create', ['month' => $month->format('Y-m')]) }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add target</a>
    </x-page-header>

    <div class="card card-body mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <a href="{{ route('targets.index', ['month' => $prev->format('Y-m')]) }}" class="btn btn-secondary" aria-label="Previous month">←</a>
            <form method="GET"><input type="month" name="month" value="{{ $month->format('Y-m') }}" class="form-input" data-autosubmit aria-label="Month"></form>
            <a href="{{ route('targets.index', ['month' => $next->format('Y-m')]) }}" class="btn btn-secondary" aria-label="Next month">→</a>
            <span class="ml-2 font-semibold text-ink-900">{{ $month->format('F Y') }}</span>
        </div>
        @if ($previousCount)
            <form method="POST" action="{{ route('targets.copy') }}" data-confirm="Copy {{ $previousCount }} target(s) from {{ $prev->format('F Y') }}? Executives who already have a target this month are skipped.">
                @csrf <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <button type="submit" class="btn btn-secondary">Copy from {{ $prev->format('M Y') }}</button>
            </form>
        @endif
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr><th>For</th><th class="text-right">Orders</th><th class="text-right">Collections</th><th class="text-right">Meetings</th><th>Products</th><th></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as ['target' => $t, 'done' => $done])
                    @php
                        $metrics = [
                            ['target' => $t->order_value, 'done' => $done['order_value'], 'money' => true],
                            ['target' => $t->collection_value, 'done' => $done['collection_value'], 'money' => true],
                            ['target' => $t->meetings, 'done' => $done['meetings'], 'money' => false],
                        ];
                    @endphp
                    <tr>
                        <td class="font-medium">{{ $t->ownerName() }}@if ($t->user && ! $t->user->is_active) <span class="badge bg-slate-100 text-slate-500">inactive</span>@endif
                            @if ($t->notes)<div class="text-xs font-normal text-slate-500">{{ $t->notes }}</div>@endif</td>
                        @foreach ($metrics as $m)
                            <td class="min-w-36 text-right tabular-nums">
                                @if ($m['target'] !== null)
                                    @php($pct = Achievement::pct($m['done'], $m['target']))
                                    <div>{{ $m['money'] ? Money::inr($m['done']) : $m['done'] }} <span class="text-slate-400">/ {{ $m['money'] ? Money::inr($m['target']) : $m['target'] }}</span></div>
                                    <div class="text-xs text-slate-500">{{ $pct !== null ? $pct.'%' : '—' }}</div>
                                    {!! $bar($pct) !!}
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                        @endforeach
                        <td class="text-sm">
                            @forelse ($t->products as $line)
                                @php($got = $done['products'][$line->product_id] ?? ['qty' => 0, 'value' => '0.00'])
                                <div class="whitespace-nowrap">{{ $line->product?->name }}:
                                    @if ($line->qty !== null){{ number_format($got['qty']) }}/{{ number_format($line->qty) }} units @endif
                                    @if ($line->value !== null){{ $line->qty !== null ? '·' : '' }} {{ Money::inr($got['value']) }}/{{ Money::inr($line->value) }} @endif
                                </div>
                            @empty
                                <span class="text-slate-400">—</span>
                            @endforelse
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <a href="{{ route('targets.edit', $t) }}" class="btn btn-secondary">Edit</a>
                            <form method="POST" action="{{ route('targets.destroy', $t) }}" class="inline" data-confirm="Delete this target?">@csrf @method('DELETE')
                                <button type="submit" class="btn btn-secondary text-red-700">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">No targets for {{ $month->format('F Y') }} yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
