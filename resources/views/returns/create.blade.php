@php
    // One row per returnable line of the original transaction, keyed by its line id.
    $rows = $invoice
        ? $invoice->lines->map(fn ($l) => ['key' => $l->id, 'name' => $l->product_name, 'code' => $l->product_code,
            'had' => $l->qty, 'had_free' => $l->free_qty, 'returned' => $l->returned_qty, 'returned_free' => $l->returned_free_qty,
            'max' => min($l->returnableQty(), $l->orderLine ? $l->orderLine->returnableQty() : PHP_INT_MAX),
            'max_free' => min($l->returnableFreeQty(), $l->orderLine ? $l->orderLine->returnableFreeQty() : PHP_INT_MAX)])
        : $order->lines->map(fn ($l) => ['key' => $l->id, 'name' => $l->product_name, 'code' => $l->product_code,
            'had' => $l->dispatched_qty, 'had_free' => $l->dispatched_free_qty, 'returned' => $l->returned_qty, 'returned_free' => $l->returned_free_qty,
            'max' => $l->returnableQty(), 'max_free' => $l->returnableFreeQty()]);
    $source = $invoice ? 'invoice '.$invoice->invoice_number : 'order '.$order->order_number;
    $customer = ($invoice ?? $order)->customer;
@endphp
<x-layouts.app title="Log a return">
    <x-page-header title="Log a return" :subtitle="$customer->firm_name.' · against '.$source.'. Logging a return does not change what the customer owes; the credit note does.'" />

    <x-error-banner :keys="['lines', 'order_id', 'invoice_id']" />

    <form method="POST" action="{{ route('returns.store') }}" class="space-y-6">
        @csrf
        @if ($invoice)<input type="hidden" name="invoice_id" value="{{ $invoice->id }}">@else<input type="hidden" name="order_id" value="{{ $order->id }}">@endif

        <section class="card card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-input name="return_date" type="date" label="Return date" :value="today()->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
            <x-select name="reason" label="Reason" :options="$reasons" placeholder="— Choose reason —" required />
            <x-input name="remarks" label="Remarks" maxlength="2000" placeholder="Batch, expiry, condition…" />
            <label class="flex items-start gap-2 text-sm sm:col-span-3">
                <input type="hidden" name="replacement" value="0">
                <input type="checkbox" name="replacement" value="1" class="mt-0.5 rounded border-slate-300" @checked(old('replacement'))>
                <span><span class="font-medium">Replacement agreed</span><span class="block text-xs text-slate-500">The returned quantity becomes pending dispatch on the order again.</span></span>
            </label>
        </section>

        <section class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Product</th><th class="text-right">{{ $invoice ? 'Billed' : 'Dispatched' }}</th><th class="text-right">Already returned</th><th class="w-32">Return qty</th><th class="w-32">Return free</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($rows as $row)
                        @php($error = $errors->first("lines.{$row['key']}.qty"))
                        <tr>
                            <td>{{ $row['name'] }} <span class="text-xs text-slate-500">{{ $row['code'] }}</span>@if ($error)<p class="form-error">{{ $error }}</p>@endif</td>
                            <td class="text-right tabular-nums">{{ $row['had'] }}@if ($row['had_free']) + {{ $row['had_free'] }}@endif</td>
                            <td class="text-right tabular-nums">{{ $row['returned'] }}@if ($row['returned_free']) + {{ $row['returned_free'] }}@endif</td>
                            <td><input type="number" min="0" max="{{ max(0, $row['max']) }}" name="lines[{{ $row['key'] }}][qty]" value="{{ old("lines.{$row['key']}.qty") }}" class="form-input py-1" aria-label="Return quantity for {{ $row['name'] }}" @disabled($row['max'] <= 0)></td>
                            <td><input type="number" min="0" max="{{ max(0, $row['max_free']) }}" name="lines[{{ $row['key'] }}][free_qty]" value="{{ old("lines.{$row['key']}.free_qty") }}" class="form-input py-1" aria-label="Return free quantity for {{ $row['name'] }}" @disabled($row['max_free'] <= 0)></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($invoice)<p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Only goods recorded as dispatched can be returned. If a line is greyed out, record its dispatch on the order first.</p>@endif
        </section>

        <div class="flex justify-end gap-2">
            <a href="{{ $invoice ? route('invoices.show', $invoice) : route('orders.show', $order) }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Log return</button>
        </div>
    </form>
</x-layouts.app>
