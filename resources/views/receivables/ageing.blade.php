@php use App\Support\Money; use App\Services\Receivables\Ageing; $t = $report['totals']; $query = array_filter(['as_of' => $filters['as_of']->toDateString(), 'customer_id' => $filters['customer_id'], 'territory_id' => $filters['territory_id']]); @endphp
<x-layouts.app title="Outstanding & ageing">
    <x-page-header title="Outstanding & ageing" :subtitle="'Unpaid invoice balances as of '.$filters['as_of']->format('d M Y').', aged from the due date.'">
        <a href="{{ route('ageing.export', $query + ['view' => $filters['view']]) }}" class="btn btn-secondary"><x-icon name="download" class="h-4 w-4" /> Excel</a>
        @can('payments.manage')
            <a href="{{ route('receipts.create') }}" class="btn btn-primary">Record receipt</a>
        @endcan
    </x-page-header>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <input type="hidden" name="view" value="{{ $filters['view'] }}">
        <x-input name="as_of" type="date" label="As of" :value="$filters['as_of']->toDateString()" :max="today()->toDateString()" />
        <x-select name="customer_id" label="Customer" :options="$customers" :value="$filters['customer_id']" placeholder="All customers" data-searchable="Search customers…" />
        <x-select name="territory_id" label="Territory" :options="$territories" :value="$filters['territory_id']" placeholder="All territories" />
        <div class="flex gap-2"><button type="submit" class="btn btn-secondary">Show</button><a href="{{ route('ageing.index') }}" class="btn btn-secondary">Today</a></div>
    </form>

    <div class="stagger mb-5 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-3 lg:grid-cols-7">
        <div class="card card-body sm:col-span-1 lg:col-span-1"><p class="text-xs text-slate-500">Total outstanding</p><p class="mt-1 text-lg font-extrabold tracking-tight tabular-nums">{{ Money::inr($t['outstanding']) }}</p></div>
        @foreach (Ageing::BANDS as $key => $label)
            <div class="card card-body"><p class="text-xs text-slate-500">{{ $key === 'not_due' ? $label : 'Overdue '.$label }}</p><p @class(['mt-1 text-lg font-extrabold tracking-tight tabular-nums', 'text-red-700' => $key !== 'not_due' && (float) $t[$key] > 0])>{{ Money::inr($t[$key]) }}</p></div>
        @endforeach
        <div class="card card-body"><p class="text-xs text-slate-500">Unapplied advances</p><p class="mt-1 text-lg font-extrabold tracking-tight tabular-nums">{{ Money::inr($t['advance']) }}</p></div>
    </div>
    <p class="mb-3 text-sm text-slate-600">Overdue <strong class="text-red-700 tabular-nums">{{ Money::inr($t['overdue']) }}</strong> of <strong class="tabular-nums">{{ Money::inr($t['outstanding']) }}</strong> outstanding. Net of advances: <strong class="tabular-nums">{{ Money::inr($t['net']) }}</strong>.</p>

    <nav class="scroll-x mb-4" aria-label="Report view">
        @foreach (['customers' => 'By customer', 'invoices' => 'By invoice'] as $key => $label)
            <a href="{{ route('ageing.index', $query + ['view' => $key]) }}" @class(['chip', 'chip-active' => $filters['view'] === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="card overflow-x-auto">
        @if ($filters['view'] === 'invoices')
            <table class="table">
                <thead><tr><th>Invoice</th><th>Customer</th><th>Due</th><th class="text-right">Total</th><th class="text-right">Balance</th><th class="text-right">Days overdue</th><th>Band</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($report['invoices'] as $row)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('invoices.show', $row->invoice) }}" class="font-medium text-brand-700 hover:underline">{{ $row->invoice->invoice_number }}</a>@if ($row->invoice->is_opening) <span class="badge bg-slate-100 text-slate-600">Opening</span>@endif<div class="text-xs text-slate-500">{{ $row->invoice->invoice_date->format('d M Y') }}</div></td>
                            <td><a href="{{ route('ledger.show', $row->invoice->customer) }}" class="hover:underline">{{ $row->invoice->customer->firm_name }}</a></td>
                            <td class="whitespace-nowrap">{{ $row->invoice->due_date->format('d M Y') }}</td>
                            <td class="text-right tabular-nums">{{ Money::inr($row->invoice->total) }}</td>
                            <td class="text-right font-medium tabular-nums">{{ Money::inr($row->balance) }}</td>
                            <td @class(['text-right tabular-nums', 'text-red-700' => $row->overdue_days > 0])>{{ $row->overdue_days ?: '—' }}</td>
                            <td class="text-sm">{{ Ageing::BANDS[$row->band] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-slate-500">Nothing outstanding.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @else
            <table class="table">
                <thead><tr><th>Customer</th><th class="text-right">Outstanding</th>@foreach (Ageing::BANDS as $label)<th class="text-right whitespace-nowrap">{{ $label }}</th>@endforeach<th class="text-right">Advance</th><th class="text-right">Net</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($report['customers'] as $row)
                        <tr>
                            <td><a href="{{ route('ledger.show', $row['customer']) }}" class="font-medium text-brand-700 hover:underline">{{ $row['customer']->firm_name }}</a><div class="text-xs text-slate-500">{{ $row['customer']->code }} · {{ $row['invoices'] }} {{ Str::plural('invoice', $row['invoices']) }}</div></td>
                            <td class="text-right font-medium tabular-nums">{{ Money::inr($row['outstanding']) }}</td>
                            @foreach (array_keys(Ageing::BANDS) as $band)
                                <td @class(['text-right tabular-nums', 'text-red-700' => $band !== 'not_due' && (float) $row[$band] > 0, 'text-slate-300' => (float) $row[$band] == 0])>{{ (float) $row[$band] ? Money::inr($row[$band]) : '—' }}</td>
                            @endforeach
                            <td class="text-right tabular-nums">{{ (float) $row['advance'] ? Money::inr($row['advance']) : '—' }}</td>
                            <td class="text-right font-medium tabular-nums">{{ Money::inr($row['net']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-slate-500">Nothing outstanding.</td></tr>
                    @endforelse
                </tbody>
                @if ($report['customers']->isNotEmpty())
                    <tfoot><tr class="bg-slate-50 font-semibold"><td>Total</td><td class="text-right tabular-nums">{{ Money::inr($t['outstanding']) }}</td>@foreach (array_keys(Ageing::BANDS) as $band)<td class="text-right tabular-nums">{{ Money::inr($t[$band]) }}</td>@endforeach<td class="text-right tabular-nums">{{ Money::inr($t['advance']) }}</td><td class="text-right tabular-nums">{{ Money::inr($t['net']) }}</td></tr></tfoot>
                @endif
            </table>
        @endif
    </div>
</x-layouts.app>
