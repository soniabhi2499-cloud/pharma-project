@php
    $rows = old('lines', $rows);
    if ($rows === []) { $rows = [[]]; }
    $customerTypes = $customerTypes ?? [];
@endphp
<x-layouts.app title="Record invoice">
    <x-page-header title="Record invoice" :subtitle="$order
        ? 'Against order '.$order->order_number.' · '.$order->customer->firm_name.'. Lines are prefilled with what is not yet billed at the booked price.'
        : 'Enter the invoice exactly as the company issued it. This is a tracking record, not a tax invoice.'" />

    <x-error-banner :keys="['order_id', 'dispatch_id']" />

    <form method="POST" action="{{ route('invoices.store') }}" class="space-y-6"
        data-order-form data-products='@json($productData)' data-customer-types='@json($customerTypes)'>
        @csrf
        @if ($order) <input type="hidden" name="order_id" value="{{ $order->id }}"> <input type="hidden" name="customer_id" value="{{ $order->customer_id }}"> @endif
        @if ($invoice->dispatch_id) <input type="hidden" name="dispatch_id" value="{{ $invoice->dispatch_id }}"> @endif

        <section class="card card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-input name="invoice_number" label="Invoice no." required maxlength="50" />
            <x-input name="invoice_date" type="date" label="Invoice date" :value="$invoice->invoice_date->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
            @unless ($order)
                <div class="sm:col-span-2">
                    <x-select name="customer_id" label="Customer" :options="$customerOptions" :value="$invoice->customer_id" placeholder="— Choose customer —" required data-searchable="Search customers…" />
                </div>
            @endunless
            <x-input name="credit_days" type="number" label="Credit period (days)" min="0" max="365"
                :placeholder="$invoice->customer_id ? (string) ($creditDays[$invoice->customer_id] ?? '') : ''"
                hint="Leave blank to use the customer's credit period. Due date = invoice date + this." />
            <x-input name="round_off" type="number" step="0.01" min="-10" max="10" label="Round-off ₹" :value="$invoice->round_off" hint="So the total matches the printed invoice." />
            <div class="sm:col-span-2"><x-input name="remarks" label="Remarks" maxlength="2000" /></div>
        </section>

        <section id="order-lines" class="card card-body" aria-labelledby="lines-heading">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="lines-heading" class="font-semibold text-ink-900">Billed products</h2>
                <p class="text-xs text-slate-500">Remove lines that are not on this invoice, or lower the quantity for partial billing.</p>
            </div>
            @error('lines') <p class="form-error mb-2">{{ $message }}</p> @enderror
            <div class="mb-1 hidden gap-2 text-xs font-medium text-slate-500 lg:grid lg:grid-cols-[minmax(0,1fr)_5.5rem_5rem_7rem_5rem_3.5rem_7.5rem_2.5rem]">
                <span>Product</span><span>Qty</span><span>Free</span><span>Rate ₹</span><span>Disc %</span><span>GST</span><span class="text-right">Amount</span><span></span>
            </div>
            <div data-row-list class="space-y-2">
                @foreach ($rows as $i => $row)
                    @include('orders.partials.line-row', ['index' => $i, 'row' => $row])
                @endforeach
            </div>
            <template data-row-template>
                @include('orders.partials.line-row', ['index' => '__INDEX__', 'row' => []])
            </template>
            <button type="button" class="btn btn-secondary btn-sm mt-3" data-add-row="order-lines"><x-icon name="plus" class="h-4 w-4" /> Add product</button>

            <dl class="mt-6 ml-auto grid max-w-xs grid-cols-2 gap-y-1 border-t border-slate-100 pt-4 text-sm">
                <dt class="text-slate-500">Gross</dt><dd class="text-right tabular-nums" data-total="gross">₹0.00</dd>
                <dt class="text-slate-500">Discount</dt><dd class="text-right tabular-nums" data-total="discount">₹0.00</dd>
                <dt class="text-slate-500">GST</dt><dd class="text-right tabular-nums" data-total="tax">₹0.00</dd>
                <dt class="font-semibold text-ink-900">Total before round-off</dt><dd class="text-right font-semibold tabular-nums text-ink-900" data-total="grand">₹0.00</dd>
                <dd class="col-span-2 text-right text-xs text-slate-400">Final amounts are calculated when you save.</dd>
            </dl>
        </section>

        <div class="flex justify-end gap-2">
            <a href="{{ $order ? route('orders.show', $order) : route('invoices.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save invoice</button>
        </div>
    </form>
</x-layouts.app>
