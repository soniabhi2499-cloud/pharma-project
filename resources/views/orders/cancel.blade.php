<x-layouts.app :title="'Cancel · '.$order->reference()">
    <x-page-header :title="'Cancel quantities · '.$order->reference()" :subtitle="$order->customer->firm_name.'. Only quantity not yet dispatched can be cancelled. The original order stays on record.'" />

    @if ($errors->any())
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('orders.cancel', $order) }}" class="space-y-6">
        @csrf
        <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">

        <section class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Product</th><th class="text-right">Pending</th><th class="text-right">Pending free</th><th class="w-32">Cancel qty</th><th class="w-32">Cancel free</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($order->lines as $line)
                        <tr>
                            <td>{{ $line->product_name }} <span class="text-xs text-slate-500">{{ $line->product_code }}</span></td>
                            <td class="text-right tabular-nums">{{ $line->pendingQty() }}</td>
                            <td class="text-right tabular-nums">{{ $line->pendingFreeQty() }}</td>
                            <td><input type="number" min="0" max="{{ $line->pendingQty() }}" name="lines[{{ $line->id }}][qty]" value="{{ old("lines.{$line->id}.qty") }}" class="form-input py-1" aria-label="Cancel quantity for {{ $line->product_name }}" @disabled($line->pendingQty() === 0)></td>
                            <td><input type="number" min="0" max="{{ $line->pendingFreeQty() }}" name="lines[{{ $line->id }}][free_qty]" value="{{ old("lines.{$line->id}.free_qty") }}" class="form-input py-1" aria-label="Cancel free quantity for {{ $line->product_name }}" @disabled($line->pendingFreeQty() === 0)></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="card card-body max-w-2xl space-y-4">
            <x-input name="reason" label="Reason" required maxlength="255" placeholder="e.g. Customer reduced the order, product out of stock" />
            {{-- The per-line button comes first so that pressing Enter never cancels the whole order. --}}
            <div class="flex flex-wrap justify-end gap-2">
                <button type="submit" name="mode" value="lines" class="btn btn-danger order-last">Cancel these quantities</button>
                <a href="{{ route('orders.show', $order) }}" class="btn btn-secondary">Back</a>
                <button type="submit" name="mode" value="all" class="btn btn-secondary text-red-700" formnovalidate
                    data-confirm-click="Cancel everything still pending on this order?">Cancel all pending</button>
            </div>
        </section>
    </form>
</x-layouts.app>
