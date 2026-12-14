<x-layouts.app :title="'Dispatch · '.$order->reference()">
    <x-page-header :title="'Record dispatch · '.$order->reference()" :subtitle="$order->customer->firm_name.'. Enter what left the warehouse; you cannot dispatch more than is pending.'" />

    <x-error-banner :keys="['order', 'lines']" />

    <form method="POST" action="{{ route('dispatches.store', $order) }}" class="space-y-6">
        @csrf
        <section class="card card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-input name="dispatch_date" type="date" label="Dispatch date" :value="today()->format('Y-m-d')" :min="$order->order_date->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
            <x-input name="reference" label="Challan / LR no." maxlength="100" />
            <x-input name="transporter" label="Transporter" maxlength="150" />
            <x-input name="tracking_number" label="Tracking no." maxlength="100" />
            <x-input name="expected_delivery_date" type="date" label="Expected delivery" />
            <x-input name="remarks" label="Remarks" maxlength="2000" />
        </section>

        <section class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Product</th><th class="text-right">Ordered</th><th class="text-right">Cancelled</th><th class="text-right">Dispatched</th><th class="text-right">Pending</th><th class="w-32">Dispatch qty</th><th class="w-32">Dispatch free</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($order->lines as $line)
                        @php($error = $errors->first("lines.{$line->id}.qty") ?: $errors->first("lines.{$line->id}.free_qty"))
                        <tr>
                            <td>{{ $line->product_name }} <span class="text-xs text-slate-500">{{ $line->pack_size }}</span>
                                @if ($line->replacement_qty)<div class="text-xs text-amber-700">Includes {{ $line->replacement_qty }} to replace returned goods</div>@endif
                                @if ($error)<p class="form-error">{{ $error }}</p>@endif
                            </td>
                            <td class="text-right tabular-nums">{{ $line->qty }}@if ($line->free_qty) + {{ $line->free_qty }}@endif</td>
                            <td class="text-right tabular-nums">{{ $line->cancelled_qty }}@if ($line->cancelled_free_qty) + {{ $line->cancelled_free_qty }}@endif</td>
                            <td class="text-right tabular-nums">{{ $line->dispatched_qty }}@if ($line->dispatched_free_qty) + {{ $line->dispatched_free_qty }}@endif</td>
                            <td class="text-right font-medium tabular-nums">{{ $line->pendingQty() }}@if ($line->pendingFreeQty()) + {{ $line->pendingFreeQty() }}@endif</td>
                            <td><input type="number" min="0" max="{{ $line->pendingQty() }}" name="lines[{{ $line->id }}][qty]" value="{{ old("lines.{$line->id}.qty", $line->pendingQty() ?: '') }}" class="form-input py-1" aria-label="Dispatch quantity for {{ $line->product_name }}" @disabled($line->pendingQty() === 0)></td>
                            <td><input type="number" min="0" max="{{ $line->pendingFreeQty() }}" name="lines[{{ $line->id }}][free_qty]" value="{{ old("lines.{$line->id}.free_qty", $line->pendingFreeQty() ?: '') }}" class="form-input py-1" aria-label="Dispatch free quantity for {{ $line->product_name }}" @disabled($line->pendingFreeQty() === 0)></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Quantities are prefilled with everything pending. Lower them for a partial dispatch.</p>
        </section>

        <div class="flex justify-end gap-2">
            <a href="{{ route('orders.show', $order) }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save dispatch</button>
        </div>
    </form>
</x-layouts.app>
