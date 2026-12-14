@php use App\Support\Money; @endphp
<x-layouts.app :title="'Receipt '.$receipt->receipt_number">
    <x-page-header :title="'Receipt '.$receipt->receipt_number" :subtitle="$receipt->customer->firm_name.' · '.$receipt->receipt_date->format('d M Y')">
        @if ($receipt->isActive())<span class="badge bg-emerald-50 text-emerald-700">Active</span>@else<span class="badge bg-red-50 text-red-700">Reversed</span>@endif
        <a href="{{ route('ledger.show', $receipt->customer) }}" class="btn btn-secondary">Customer ledger</a>
    </x-page-header>

    <x-error-banner :keys="['receipt', 'allocations']" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <x-detail label="Amount"><span class="text-lg font-semibold">{{ Money::inr($receipt->amount) }}</span></x-detail>
                    <x-detail label="Allocated">{{ Money::inr($receipt->allocated_amount) }}</x-detail>
                    <x-detail label="Advance (unapplied)">{{ Money::inr($receipt->unallocated_amount) }}</x-detail>
                    <x-detail label="Customer"><a href="{{ route('customers.show', $receipt->customer) }}" class="text-brand-700 hover:underline">{{ $receipt->customer->firm_name }}</a></x-detail>
                    <x-detail label="Mode">{{ $receipt->mode->label() }}</x-detail>
                    <x-detail label="Reference">{{ $receipt->reference }}</x-detail>
                    <x-detail label="Cheque date">{{ $receipt->instrument_date?->format('d M Y') }}</x-detail>
                    <x-detail label="Bank">{{ $receipt->bank }}</x-detail>
                    <x-detail label="Recorded by">{{ $receipt->user->name }} · {{ $receipt->created_at->format('d M Y, h:i A') }}</x-detail>
                    @if ($receipt->notes)<div class="sm:col-span-3"><x-detail label="Notes"><span class="whitespace-pre-line">{{ $receipt->notes }}</span></x-detail></div>@endif
                    @unless ($receipt->isActive())
                        <div class="sm:col-span-3"><x-detail label="Reversed">{{ $receipt->reversed_at->format('d M Y, h:i A') }} — {{ $receipt->reversal_reason }}</x-detail></div>
                    @endunless
                </dl>
            </section>

            <section class="card overflow-x-auto">
                <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Applied to</h2>
                <table class="table">
                    <thead><tr><th>Invoice</th><th>Allocated on</th><th>By</th><th class="text-right">Amount</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($receipt->allocations as $allocation)
                            <tr @class(['text-slate-400 line-through' => ! $receipt->isActive()])>
                                <td><a href="{{ route('invoices.show', $allocation->invoice) }}" class="text-brand-700 hover:underline">{{ $allocation->invoice->invoice_number }}</a></td>
                                <td>{{ $allocation->allocated_on->format('d M Y') }}</td>
                                <td>{{ $allocation->user->name }}</td>
                                <td class="text-right tabular-nums">{{ Money::inr($allocation->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-sm text-slate-500">Not applied to any invoice yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            @can('payments.manage')
                @if ($receipt->isActive() && (float) $receipt->unallocated_amount > 0)
                    <form method="POST" action="{{ route('receipts.allocate', $receipt) }}" class="card" data-allocation-form data-available="{{ $receipt->unallocated_amount }}">
                        @csrf
                        <input type="hidden" name="lock_version" value="{{ $receipt->lock_version }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-100 px-5 py-3">
                            <h2 class="font-semibold text-ink-900">Apply the advance</h2>
                            <span class="text-sm text-slate-600">Available {{ Money::inr($receipt->unallocated_amount) }}</span>
                        </div>
                        @include('receipts.partials.allocation-table', ['invoices' => $openInvoices])
                        @if ($openInvoices->isNotEmpty())
                            <div class="flex justify-end px-5 pb-4"><button type="submit" class="btn btn-primary">Apply</button></div>
                        @endif
                    </form>
                @endif
            @endcan
        </div>

        @can('payments.manage')
            @if ($receipt->isActive())
                <form method="POST" action="{{ route('receipts.reverse', $receipt) }}" class="card card-body h-fit space-y-3" data-confirm="Reverse this receipt? The invoices it paid become unpaid again.">
                    @csrf
                    <h2 class="font-semibold text-ink-900">Reverse receipt</h2>
                    <p class="text-xs text-slate-500">For a bounced cheque or a receipt entered by mistake. The record is kept, marked reversed, and appears in the ledger.</p>
                    <input type="hidden" name="lock_version" value="{{ $receipt->lock_version }}">
                    <x-input name="reason" label="Reason" required maxlength="255" placeholder="e.g. Cheque bounced" />
                    <button type="submit" class="btn btn-secondary w-full text-red-700">Reverse</button>
                </form>
            @endif
        @endcan
    </div>
</x-layouts.app>
