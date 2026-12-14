@php use App\Support\Money; use App\Http\Controllers\Fulfilment\InvoiceController; @endphp
<x-layouts.app title="Invoices">
    <x-page-header title="Invoices" subtitle="The company's invoices, recorded for tracking what each customer owes.">
        @can('fulfilment.manage')
            <a href="{{ route('invoices.create') }}" class="btn btn-secondary">Invoice without order</a>
        @endcan
    </x-page-header>

    <div class="stagger mb-5 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-3">
        <div class="card card-body"><p class="text-sm text-slate-500">Billed</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($summary['billed']) }}</p></div>
        <a href="{{ route('invoices.index', array_merge(request()->except('page', 'status'), ['status' => 'outstanding'])) }}" class="card card-body block"><p class="text-sm text-slate-500">Outstanding</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($summary['outstanding']) }}</p></a>
        <a href="{{ route('invoices.index', array_merge(request()->except('page', 'status'), ['status' => 'overdue'])) }}" class="card card-body block"><p class="text-sm text-slate-500">Overdue</p><p @class(['mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums', 'text-red-700' => (float) $summary['overdue'] > 0])>{{ Money::inr($summary['overdue']) }}</p></a>
    </div>

    <nav class="scroll-x mb-4" aria-label="Invoice status">
        @foreach (InvoiceController::FILTERS as $key => $label)
            <a href="{{ route('invoices.index', array_merge(request()->except('page', 'status'), ['status' => $key])) }}"
                @class(['chip', 'chip-active' => $filters['status'] === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Invoice, order no. or customer" />
        <x-select name="customer_id" label="Customer" :options="$customers" :value="$filters['customer_id'] ?? ''" placeholder="All customers" />
        <x-input name="from" type="date" label="Invoice date from" :value="$filters['from'] ?? ''" />
        <x-input name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary">Filter</button>
            <a href="{{ route('invoices.index') }}" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Invoice</th><th>Customer</th><th>Order</th><th class="text-right">Total</th><th class="text-right">Balance</th><th>Due</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($invoices as $invoice)
                    @php($state = $invoice->paymentState())
                    <tr>
                        <td class="whitespace-nowrap">
                            <a href="{{ route('invoices.show', $invoice) }}" class="font-medium text-brand-700 hover:underline">{{ $invoice->invoice_number }}</a>
                            <div class="text-xs text-slate-500">{{ $invoice->invoice_date->format('d M Y') }}</div>
                        </td>
                        <td>{{ $invoice->customer->firm_name }}</td>
                        <td class="whitespace-nowrap">@if ($invoice->order)<a href="{{ route('orders.show', $invoice->order_id) }}" class="text-brand-700 hover:underline">{{ $invoice->order->order_number }}</a>@else — @endif</td>
                        <td class="text-right tabular-nums">{{ Money::inr($invoice->total) }}</td>
                        <td class="text-right font-medium tabular-nums">{{ $invoice->isActive() ? Money::inr($invoice->balance) : '—' }}</td>
                        <td class="whitespace-nowrap text-sm">{{ $invoice->due_date->format('d M Y') }}@if ($invoice->overdueDays())<div class="text-xs text-red-700">{{ $invoice->overdueDays() }} days overdue</div>@endif</td>
                        <td>
                            @if ($state)<span class="badge {{ $state->badgeClasses() }}">{{ $state->label() }}</span>
                            @else<span class="badge bg-red-50 text-red-700">Cancelled</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">No invoices match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $invoices->links() }}</div>
</x-layouts.app>
