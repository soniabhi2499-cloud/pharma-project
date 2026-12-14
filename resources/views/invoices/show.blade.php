@php use App\Support\Money; use App\Enums\CreditNoteStatus; $state = $invoice->paymentState(); @endphp
<x-layouts.app :title="'Invoice '.$invoice->invoice_number">
    <x-page-header :title="'Invoice '.$invoice->invoice_number" :subtitle="$invoice->customer->firm_name.' · '.$invoice->invoice_date->format('d M Y')">
        @if ($state)<span class="badge {{ $state->badgeClasses() }}">{{ $state->label() }}</span>@else<span class="badge bg-red-50 text-red-700">Cancelled</span>@endif
        @if ($invoice->is_opening)<span class="badge bg-slate-100 text-slate-600">Opening due</span>@endif
        @can('payments.manage')
            @if ($invoice->isActive() && (float) $invoice->balance > 0)
                <a href="{{ route('receipts.create', ['customer' => $invoice->customer_id]) }}" class="btn btn-primary">Record receipt</a>
            @endif
        @endcan
        @can('fulfilment.manage')
            @if ($invoice->isActive())
                <a href="{{ route('invoices.edit', $invoice) }}" class="btn btn-secondary">Edit details</a>
                @unless ($invoice->is_opening)<a href="{{ route('returns.create', ['invoice' => $invoice->id]) }}" class="btn btn-secondary">Log return</a>@endunless
                <a href="{{ route('credit-notes.create', ['invoice' => $invoice->id]) }}" class="btn btn-secondary">Record credit note</a>
            @endif
        @endcan
    </x-page-header>

    <x-error-banner :keys="['invoice']" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <x-detail label="Customer"><a href="{{ route('customers.show', $invoice->customer) }}" class="text-brand-700 hover:underline">{{ $invoice->customer->firm_name }}</a></x-detail>
                    <x-detail label="Order">@if ($invoice->order)<a href="{{ route('orders.show', $invoice->order) }}" class="text-brand-700 hover:underline">{{ $invoice->order->order_number }}</a>@endif</x-detail>
                    <x-detail label="Dispatch">@if ($invoice->dispatch)<a href="{{ route('dispatches.show', $invoice->dispatch) }}" class="text-brand-700 hover:underline">{{ $invoice->dispatch->dispatch_number }}</a>@endif</x-detail>
                    <x-detail label="Credit period">{{ $invoice->credit_days }} days</x-detail>
                    <x-detail label="Due date">{{ $invoice->due_date->format('d M Y') }}@if ($invoice->overdueDays()) <span class="text-red-700">· {{ $invoice->overdueDays() }} days overdue</span>@endif</x-detail>
                    <x-detail label="Recorded by">{{ $invoice->user->name }}</x-detail>
                    @if ($invoice->remarks)<div class="sm:col-span-3"><x-detail label="Remarks"><span class="whitespace-pre-line">{{ $invoice->remarks }}</span></x-detail></div>@endif
                    @unless ($invoice->isActive())
                        <div class="sm:col-span-3"><x-detail label="Cancelled">{{ $invoice->cancelled_at->format('d M Y, h:i A') }} — {{ $invoice->cancel_reason }}</x-detail></div>
                    @endunless
                </dl>
            </section>

            @if ($invoice->is_opening)
                <p class="card card-body text-sm text-slate-600">Opening due: a bill that was unpaid before the CRM was used. It has no product lines.</p>
            @else
            <section class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Product</th><th class="text-right">Qty</th><th class="text-right">Free</th><th class="text-right">Rate</th><th class="text-right">Disc</th><th class="text-right">Taxable</th><th class="text-right">GST</th><th class="text-right">Amount</th><th class="text-right">Returned</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($invoice->lines as $line)
                            <tr>
                                <td>{{ $line->product_name }} <div class="text-xs text-slate-500">{{ $line->product_code }}@if ($line->pack_size) · {{ $line->pack_size }}@endif</div></td>
                                <td class="text-right tabular-nums">{{ $line->qty }}</td>
                                <td class="text-right tabular-nums">{{ $line->free_qty ?: '' }}</td>
                                <td class="text-right tabular-nums">{{ Money::inr($line->rate) }}</td>
                                <td class="text-right tabular-nums">{{ (float) $line->discount_percent ? rtrim(rtrim($line->discount_percent, '0'), '.').'%' : '' }}</td>
                                <td class="text-right tabular-nums">{{ Money::inr($line->taxable_amount) }}</td>
                                <td class="text-right tabular-nums">{{ Money::inr($line->tax_amount) }} <span class="text-xs text-slate-500">{{ rtrim(rtrim($line->gst_rate, '0'), '.') }}%</span></td>
                                <td class="text-right tabular-nums">{{ Money::inr($line->line_total) }}</td>
                                <td class="text-right tabular-nums">{{ $line->returned_qty ?: '' }}@if ($line->returned_free_qty) + {{ $line->returned_free_qty }}@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            @endif

            <section class="card">
                <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Payments received</h2>
                <ul class="divide-y divide-slate-100">
                    @forelse ($invoice->allocations as $allocation)
                        <li @class(['flex flex-wrap items-center justify-between gap-2 px-5 py-2.5 text-sm', 'text-slate-400' => ! $allocation->receipt->isActive()])>
                            <span><a href="{{ route('receipts.show', $allocation->receipt) }}" class="font-medium text-brand-700 hover:underline">{{ $allocation->receipt->receipt_number }}</a>
                                <span class="text-slate-500">· {{ $allocation->allocated_on->format('d M Y') }} · {{ $allocation->receipt->mode->shortLabel() }}</span></span>
                            <span class="tabular-nums">{{ Money::inr($allocation->amount) }} @unless ($allocation->receipt->isActive())<span class="badge bg-red-50 text-red-700">Reversed</span>@endunless</span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">No payments applied yet.</li>
                    @endforelse
                </ul>
            </section>

            <section class="card">
                <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Credit notes</h2>
                <ul class="divide-y divide-slate-100">
                    @forelse ($invoice->creditNotes as $note)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-2.5 text-sm">
                            <span><a href="{{ route('credit-notes.show', $note) }}" class="font-medium text-brand-700 hover:underline">{{ $note->credit_note_number }}</a> <span class="text-slate-500">· {{ $note->credit_date->format('d M Y') }} · {{ $note->reason }}</span></span>
                            <span class="flex items-center gap-2"><span class="tabular-nums">{{ Money::inr($note->amount) }}</span><span class="badge {{ $note->status->badgeClasses() }}">{{ $note->status->label() }}</span></span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">No credit notes.</li>
                    @endforelse
                </ul>
            </section>

            @if ($invoice->returns->isNotEmpty())
                <section class="card">
                    <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Returns against this invoice</h2>
                    <ul class="divide-y divide-slate-100">
                        @foreach ($invoice->returns as $return)
                            <li class="flex justify-between px-5 py-2.5 text-sm">
                                <span><a href="{{ route('returns.show', $return) }}" class="font-medium text-brand-700 hover:underline">{{ $return->return_number }}</a> <span class="text-slate-500">· {{ $return->return_date->format('d M Y') }} · {{ $return->reason->label() }}</span></span>
                                <span class="tabular-nums">{{ Money::inr($return->value) }} @unless ($return->isActive())<span class="badge bg-red-50 text-red-700">Cancelled</span>@endunless</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <div class="space-y-6">
            <section class="card card-body">
                <h2 class="mb-3 font-semibold text-ink-900">Amounts</h2>
                <dl class="grid grid-cols-2 gap-y-1 text-sm">
                    <dt class="text-slate-500">Gross</dt><dd class="text-right tabular-nums">{{ Money::inr($invoice->gross_total) }}</dd>
                    <dt class="text-slate-500">Discount</dt><dd class="text-right tabular-nums">− {{ Money::inr($invoice->discount_total) }}</dd>
                    <dt class="text-slate-500">Taxable</dt><dd class="text-right tabular-nums">{{ Money::inr($invoice->taxable_total) }}</dd>
                    <dt class="text-slate-500">GST</dt><dd class="text-right tabular-nums">{{ Money::inr($invoice->tax_total) }}</dd>
                    @if ((float) $invoice->round_off)<dt class="text-slate-500">Round-off</dt><dd class="text-right tabular-nums">{{ Money::inr($invoice->round_off) }}</dd>@endif
                    <dt class="font-medium">Invoice total</dt><dd class="text-right font-medium tabular-nums">{{ Money::inr($invoice->total) }}</dd>
                    <dt class="text-slate-500">Credit notes</dt><dd class="text-right tabular-nums">− {{ Money::inr($invoice->credited_amount) }}</dd>
                    <dt class="text-slate-500">Payments</dt><dd class="text-right tabular-nums">− {{ Money::inr($invoice->paid_amount) }}</dd>
                    <dt class="border-t border-slate-100 pt-1 font-semibold text-ink-900">Balance</dt><dd class="border-t border-slate-100 pt-1 text-right font-semibold tabular-nums text-ink-900">{{ Money::inr($invoice->balance) }}</dd>
                </dl>
                @php($pending = $invoice->creditNotes->where('status', CreditNoteStatus::Pending)->sum('amount'))
                @if ($pending > 0)<p class="mt-2 text-xs text-amber-700">{{ Money::inr($pending) }} in credit notes awaiting confirmation is not deducted yet.</p>@endif
            </section>

            @can('fulfilment.manage')
                @if ($invoice->isActive())
                    <form method="POST" action="{{ route('invoices.cancel', $invoice) }}" class="card card-body space-y-3" data-confirm="Cancel this invoice? The record is kept, marked cancelled.">
                        @csrf
                        <h2 class="font-semibold text-ink-900">Cancel invoice</h2>
                        <p class="text-xs text-slate-500">For an invoice entered by mistake, or one the company cancelled. Its quantity can then be billed again.</p>
                        <input type="hidden" name="lock_version" value="{{ $invoice->lock_version }}">
                        <x-input name="reason" label="Reason" required maxlength="255" />
                        <button type="submit" class="btn btn-secondary w-full text-red-700">Cancel invoice</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>
</x-layouts.app>
