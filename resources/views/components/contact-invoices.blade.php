@props(['customer'])
@php
    use App\Support\Money;
    $invoices = \App\Models\Invoice::where('customer_id', $customer->id)->latest('invoice_date')->latest('id')->limit(10)->get();
    $outstanding = (string) \App\Models\Invoice::outstanding()->where('customer_id', $customer->id)->sum('balance');
    $overdue = (string) \App\Models\Invoice::overdue()->where('customer_id', $customer->id)->sum('balance');
@endphp
<section class="card" aria-labelledby="invoices-heading">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
        <h2 id="invoices-heading" class="font-semibold text-ink-900">Invoices</h2>
        <div class="flex flex-wrap items-center gap-3 text-sm">
            <span>Outstanding <strong class="tabular-nums">{{ Money::inr($outstanding) }}</strong></span>
            @if ((float) $overdue > 0)<span class="text-red-700">Overdue <strong class="tabular-nums">{{ Money::inr($overdue) }}</strong></span>@endif
            @php($advance = (string) \App\Models\Receipt::active()->where('customer_id', $customer->id)->sum('unallocated_amount'))
            @if ((float) $advance > 0)<span>Advance <strong class="tabular-nums">{{ Money::inr($advance) }}</strong></span>@endif
            @if ($invoices->isNotEmpty())<a href="{{ route('invoices.index', ['customer_id' => $customer->id]) }}" class="text-brand-700 hover:underline">All invoices</a>@endif
            @can('payments.view')<a href="{{ route('ledger.show', $customer) }}" class="text-brand-700 hover:underline">Ledger</a>@endcan
            @can('payments.manage')
                <a href="{{ route('receipts.create', ['customer' => $customer->id]) }}" class="btn btn-secondary py-1">Record receipt</a>
                <a href="{{ route('opening-dues.create', ['customer' => $customer->id]) }}" class="text-brand-700 hover:underline">Add opening due</a>
            @endcan
        </div>
    </div>
    <ul class="divide-y divide-slate-100">
        @forelse ($invoices as $invoice)
            @php($state = $invoice->paymentState())
            <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-2.5 text-sm">
                <span><a href="{{ route('invoices.show', $invoice) }}" class="font-medium text-brand-700 hover:underline">{{ $invoice->invoice_number }}</a>
                    <span class="text-slate-500">· {{ $invoice->invoice_date->format('d M Y') }} · due {{ $invoice->due_date->format('d M Y') }}</span></span>
                <span class="flex items-center gap-2">
                    <span class="tabular-nums">{{ Money::inr($invoice->total) }}</span>
                    @if ($state)<span class="badge {{ $state->badgeClasses() }}">{{ $state->label() }}</span>@else<span class="badge bg-red-50 text-red-700">Cancelled</span>@endif
                </span>
            </li>
        @empty
            <li class="px-5 py-6 text-center text-sm text-slate-500">No invoices recorded.</li>
        @endforelse
    </ul>
</section>
