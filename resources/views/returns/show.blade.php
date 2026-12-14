@php use App\Support\Money; @endphp
<x-layouts.app :title="'Return '.$return->return_number">
    <x-page-header :title="'Return '.$return->return_number" :subtitle="$return->customer->firm_name.' · '.$return->return_date->format('d M Y')">
        @if ($return->isActive())<span class="badge bg-emerald-50 text-emerald-700">Active</span>@else<span class="badge bg-red-50 text-red-700">Cancelled</span>@endif
        @can('fulfilment.manage')
            @if ($return->isActive())
                <a href="{{ route('credit-notes.create', ['return' => $return->id]) }}" class="btn btn-primary">Record credit note</a>
            @endif
        @endcan
    </x-page-header>

    <x-error-banner :keys="['return']" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <x-detail label="Customer"><a href="{{ route('customers.show', $return->customer) }}" class="text-brand-700 hover:underline">{{ $return->customer->firm_name }}</a></x-detail>
                    <x-detail label="Invoice">@if ($return->invoice)<a href="{{ route('invoices.show', $return->invoice) }}" class="text-brand-700 hover:underline">{{ $return->invoice->invoice_number }}</a>@endif</x-detail>
                    <x-detail label="Order">@if ($return->order)<a href="{{ route('orders.show', $return->order) }}" class="text-brand-700 hover:underline">{{ $return->order->order_number }}</a>@endif</x-detail>
                    <x-detail label="Reason">{{ $return->reason->label() }}</x-detail>
                    <x-detail label="Replacement">{{ $return->replacement ? 'Agreed — pending dispatch on the order' : 'No' }}</x-detail>
                    <x-detail label="Logged by">{{ $return->user->name }}</x-detail>
                    @if ($return->remarks)<div class="sm:col-span-3"><x-detail label="Remarks"><span class="whitespace-pre-line">{{ $return->remarks }}</span></x-detail></div>@endif
                    @unless ($return->isActive())
                        <div class="sm:col-span-3"><x-detail label="Cancelled">{{ $return->cancelled_at->format('d M Y, h:i A') }} — {{ $return->cancel_reason }}</x-detail></div>
                    @endunless
                </dl>
            </section>

            <section class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Product</th><th class="text-right">Qty</th><th class="text-right">Free</th><th class="text-right">Rate</th><th class="text-right">Value (incl. GST)</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($return->lines as $line)
                            <tr>
                                <td>{{ $line->product_name }} <span class="text-xs text-slate-500">{{ $line->product_code }}</span></td>
                                <td class="text-right tabular-nums">{{ $line->qty }}</td>
                                <td class="text-right tabular-nums">{{ $line->free_qty ?: '' }}</td>
                                <td class="text-right tabular-nums">{{ Money::inr($line->rate) }}</td>
                                <td class="text-right tabular-nums">{{ Money::inr($line->amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="4" class="text-right font-medium">Total</td><td class="text-right font-semibold tabular-nums">{{ Money::inr($return->value) }}</td></tr></tfoot>
                </table>
            </section>

            <section class="card">
                <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Credit notes</h2>
                <ul class="divide-y divide-slate-100">
                    @forelse ($return->creditNotes as $note)
                        <li class="flex justify-between px-5 py-2.5 text-sm">
                            <a href="{{ route('credit-notes.show', $note) }}" class="font-medium text-brand-700 hover:underline">{{ $note->credit_note_number }}</a>
                            <span class="flex items-center gap-2"><span class="tabular-nums">{{ Money::inr($note->amount) }}</span><span class="badge {{ $note->status->badgeClasses() }}">{{ $note->status->label() }}</span></span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">No credit note yet. The customer's balance is unchanged until one is confirmed.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        @can('fulfilment.manage')
            @if ($return->isActive())
                <form method="POST" action="{{ route('returns.cancel', $return) }}" class="card card-body h-fit space-y-3" data-confirm="Cancel this return? The record is kept, marked cancelled.">
                    @csrf
                    <h2 class="font-semibold text-ink-900">Cancel return</h2>
                    <p class="text-xs text-slate-500">For a return logged by mistake. Cancel its credit note first, if any.</p>
                    <x-input name="reason" label="Reason" required maxlength="255" />
                    <button type="submit" class="btn btn-secondary w-full text-red-700">Cancel return</button>
                </form>
            @endif
        @endcan
    </div>
</x-layouts.app>
