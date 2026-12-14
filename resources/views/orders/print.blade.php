@php use App\Support\Money; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $order->reference() }} · {{ $order->customer->firm_name }}</title>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff; } @page { margin: 12mm; } }</style>
</head>
<body class="bg-slate-100 font-sans text-slate-900">
    <div class="no-print mx-auto flex max-w-3xl justify-end gap-2 px-4 pt-4">
        <a href="{{ route('orders.show', $order) }}" class="btn btn-secondary">Back</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Print / save as PDF</button>
    </div>
    <main class="mx-auto my-4 max-w-3xl bg-white p-8 shadow-sm print:my-0 print:p-0 print:shadow-none">
        <header class="flex justify-between gap-6 border-b border-slate-200 pb-4">
            <div>
                <p class="text-lg font-bold">{{ $order->workspace->legal_name ?: $order->workspace->name }}</p>
                <p class="text-xs text-slate-600">{{ collect([$order->workspace->address, $order->workspace->city, $order->workspace->pincode])->filter()->implode(', ') }}</p>
                <p class="text-xs text-slate-600">@if ($order->workspace->phone)Ph {{ $order->workspace->phone }} @endif @if ($order->workspace->gstin)· GSTIN {{ $order->workspace->gstin }}@endif</p>
            </div>
            <div class="text-right">
                <p class="text-sm font-semibold tracking-wide text-slate-500 uppercase">Order summary</p>
                <p class="text-lg font-bold">{{ $order->reference() }}</p>
                <p class="text-xs text-slate-600">{{ $order->order_date->format('d M Y') }} · {{ $order->status->label() }}</p>
            </div>
        </header>

        <section class="grid grid-cols-2 gap-6 py-4 text-sm">
            <div>
                <p class="text-xs font-semibold text-slate-500 uppercase">Customer</p>
                <p class="font-medium">{{ $order->customer->firm_name }}</p>
                <p class="text-xs text-slate-600">{{ collect([$order->customer->address, $order->customer->city])->filter()->implode(', ') }}</p>
                @if ($order->customer->gstin)<p class="text-xs text-slate-600">GSTIN {{ $order->customer->gstin }}</p>@endif
            </div>
            <div class="text-right">
                @if ($order->expected_dispatch_date)<p><span class="text-slate-500">Expected dispatch:</span> {{ $order->expected_dispatch_date->format('d M Y') }}</p>@endif
                <p><span class="text-slate-500">Booked by:</span> {{ $order->user->name }}</p>
            </div>
        </section>

        <table class="w-full text-sm">
            <thead class="border-y border-slate-300 text-left text-xs text-slate-600 uppercase">
                <tr><th class="py-2">#</th><th>Product</th><th class="text-right">Qty</th><th class="text-right">Free</th><th class="text-right">Rate</th><th class="text-right">Disc</th><th class="text-right">GST</th><th class="text-right">Amount</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($order->lines as $line)
                    @php($qty = $line->qty - $line->cancelled_qty)
                    @php($free = $line->free_qty - $line->cancelled_free_qty)
                    @if ($qty > 0 || $free > 0)
                        <tr>
                            <td class="py-1.5">{{ $loop->iteration }}</td>
                            <td>{{ $line->product_name }} <span class="text-xs text-slate-500">{{ $line->pack_size }}</span></td>
                            <td class="text-right tabular-nums">{{ $qty }}</td>
                            <td class="text-right tabular-nums">{{ $free ?: '' }}</td>
                            <td class="text-right tabular-nums">{{ Money::inr($line->rate) }}</td>
                            <td class="text-right tabular-nums">{{ (float) $line->discount_percent ? rtrim(rtrim($line->discount_percent, '0'), '.').'%' : '' }}</td>
                            <td class="text-right tabular-nums">{{ rtrim(rtrim($line->gst_rate, '0'), '.') }}%</td>
                            <td class="text-right tabular-nums">{{ Money::inr($line->net_amount) }}</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>

        <div class="mt-4 ml-auto w-64 border-t border-slate-300 pt-2 text-sm">
            <p class="flex justify-between font-semibold"><span>Total (incl. GST)</span><span class="tabular-nums">{{ Money::inr($order->net_total) }}</span></p>
        </div>
        @if ($order->remarks)<p class="mt-6 text-sm"><span class="text-slate-500">Remarks:</span> {{ $order->remarks }}</p>@endif
        <p class="mt-8 text-xs text-slate-500">This is an order summary for confirmation, not a tax invoice.</p>
    </main>
</body>
</html>
