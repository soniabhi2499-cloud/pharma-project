@php
    $editing = $order->exists;
    $rows = old('lines', $lines);
    if ($rows === []) { $rows = [[]]; }
@endphp
<x-layouts.app :title="$editing ? 'Edit '.$order->reference() : 'New order'">
    <x-page-header :title="$editing ? 'Edit '.$order->reference() : 'New order'" subtitle="Book the order against the customer who buys. A doctor reference is for tracking demand only." />

    @error('order') <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</div> @enderror

    <form method="POST" action="{{ $editing ? route('orders.update', $order) : route('orders.store') }}" class="space-y-6"
        data-order-form data-products='@json($productData)' data-customer-types='@json($customerTypes)'>
        @csrf
        @if ($editing) @method('PUT') <input type="hidden" name="lock_version" value="{{ $order->lock_version }}"> @endif
        @if ($order->visit_id) <input type="hidden" name="visit_id" value="{{ $order->visit_id }}"> @endif

        <section class="card card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2">
                <x-select name="customer_id" label="Customer (buyer)" :options="$customerOptions" :value="$order->customer_id" placeholder="— Choose stockist or chemist —" required data-searchable="Search customers…" />
            </div>
            <x-input name="order_date" type="date" label="Order date" :value="$order->order_date?->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
            <x-input name="expected_dispatch_date" type="date" label="Expected dispatch" :value="$order->expected_dispatch_date?->format('Y-m-d')" />
            <div class="sm:col-span-2">
                <x-select name="doctor_id" label="Doctor reference (optional)" :options="$doctors" :value="$order->doctor_id" placeholder="— None —" data-searchable="Search doctors…" />
            </div>
            <div class="sm:col-span-2"><x-input name="remarks" label="Remarks" :value="$order->remarks" maxlength="2000" /></div>
            @if ($order->visit_id)
                <p class="text-xs text-slate-500 sm:col-span-4">Linked to the <a href="{{ route('visits.show', $order->visit_id) }}" class="text-brand-700 underline">visit</a> this order came from.</p>
            @endif
        </section>

        <section id="order-lines" class="card card-body" aria-labelledby="lines-heading">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="lines-heading" class="font-semibold text-ink-900">Products</h2>
                <p class="text-xs text-slate-500">Rate defaults to the stockist or retailer rate for the customer. GST comes from the product.</p>
            </div>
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
            @error('lines') <p class="form-error">{{ $message }}</p> @enderror
            <button type="button" class="btn btn-secondary btn-sm mt-3" data-add-row="order-lines"><x-icon name="plus" class="h-4 w-4" /> Add product</button>

            <dl class="mt-6 ml-auto grid max-w-xs grid-cols-2 gap-y-1 border-t border-slate-100 pt-4 text-sm">
                <dt class="text-slate-500">Gross</dt><dd class="text-right tabular-nums" data-total="gross">₹0.00</dd>
                <dt class="text-slate-500">Discount</dt><dd class="text-right tabular-nums" data-total="discount">₹0.00</dd>
                <dt class="text-slate-500">GST</dt><dd class="text-right tabular-nums" data-total="tax">₹0.00</dd>
                <dt class="font-semibold text-ink-900">Total</dt><dd class="text-right font-semibold tabular-nums text-ink-900" data-total="grand">₹0.00</dd>
                <dd class="col-span-2 text-right text-xs text-slate-400">Final amounts are calculated when you save.</dd>
            </dl>
        </section>

        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ $editing ? route('orders.show', $order) : route('orders.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" name="action" value="draft" class="btn btn-secondary">Save draft</button>
            <button type="submit" name="action" value="confirm" class="btn btn-primary">Save &amp; confirm order</button>
        </div>
    </form>
</x-layouts.app>
