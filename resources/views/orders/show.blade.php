@php use App\Support\Money; @endphp
<x-layouts.app :title="$order->reference()">
    <x-page-header :title="$order->reference()" :subtitle="$order->customer->firm_name.' · '.$order->order_date->format('d M Y')">
        <span class="badge {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
        <a href="{{ route('orders.print', $order) }}" target="_blank" class="btn btn-secondary">Print / PDF</a>
        <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-secondary">Share on WhatsApp</a>
        @can('fulfilment.manage')
            @if ($order->status->isOpen())
                <a href="{{ route('dispatches.create', $order) }}" class="btn btn-primary">Record dispatch</a>
            @endif
            @if (! $order->isDraft() && $order->lines->contains(fn ($l) => $l->unbilledQty() > 0 || $l->unbilledFreeQty() > 0))
                <a href="{{ route('invoices.create', ['order' => $order->id]) }}" class="btn btn-secondary">Record invoice</a>
            @endif
            @if ($order->lines->contains(fn ($l) => $l->returnableQty() > 0 || $l->returnableFreeQty() > 0))
                <a href="{{ route('returns.create', ['order' => $order->id]) }}" class="btn btn-secondary">Log return</a>
            @endif
        @endcan
        @can('orders.manage')
            @if ($order->isDraft())
                <a href="{{ route('orders.edit', $order) }}" class="btn btn-secondary">Edit</a>
                <form method="POST" action="{{ route('orders.destroy', $order) }}" data-confirm="Discard this draft? It has not been booked.">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-secondary text-red-700">Discard</button>
                </form>
                <form method="POST" action="{{ route('orders.confirm', $order) }}">
                    @csrf
                    <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">
                    <button type="submit" class="btn btn-primary">Confirm order</button>
                </form>
            @elseif ($order->status !== \App\Enums\OrderStatus::Cancelled)
                <a href="{{ route('orders.edit', $order) }}" class="btn btn-secondary">Edit details</a>
                @if ($order->status->isOpen())
                    <a href="{{ route('orders.cancel-form', $order) }}" class="btn btn-secondary text-red-700">Cancel quantities</a>
                @endif
            @endif
        @endcan
    </x-page-header>

    @error('order') <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</div> @enderror

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <x-detail label="Customer"><a href="{{ route('customers.show', $order->customer) }}" class="text-brand-700 hover:underline">{{ $order->customer->firm_name }}</a> <span class="text-xs text-slate-500">{{ $order->customer->type->label() }}</span></x-detail>
                    <x-detail label="Doctor reference">@if ($order->doctor)<a href="{{ route('doctors.show', $order->doctor) }}" class="text-brand-700 hover:underline">{{ $order->doctor->name }}</a>@endif</x-detail>
                    <x-detail label="From visit">@if ($order->visit)<a href="{{ route('visits.show', $order->visit) }}" class="text-brand-700 hover:underline">{{ $order->visit->visited_at->format('d M Y') }}</a>@endif</x-detail>
                    <x-detail label="Expected dispatch">
                        {{ $order->expected_dispatch_date?->format('d M Y') }}
                        @if ($order->isDispatchOverdue())<span class="badge bg-red-50 text-red-700">Overdue</span>@endif
                    </x-detail>
                    <x-detail label="Booked by">{{ $order->user->name }}</x-detail>
                    <x-detail label="Confirmed">{{ $order->confirmed_at?->format('d M Y, h:i A') }}</x-detail>
                    @if ($order->remarks)<div class="sm:col-span-3"><x-detail label="Remarks"><span class="whitespace-pre-line">{{ $order->remarks }}</span></x-detail></div>@endif
                </dl>
            </section>

            <section class="card overflow-x-auto" aria-labelledby="lines-heading">
                <h2 id="lines-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Products</h2>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th><th class="text-right">Ordered</th><th class="text-right">Cancelled</th><th class="text-right">Dispatched</th><th class="text-right">Returned</th><th class="text-right">Pending</th><th class="text-right">Billed</th>
                            <th class="text-right">Rate</th><th class="text-right">Disc</th><th class="text-right">GST</th><th class="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($order->lines as $line)
                            <tr>
                                <td>
                                    <span class="font-medium text-slate-900">{{ $line->product_name }}</span>
                                    <div class="text-xs text-slate-500">{{ $line->product_code }}@if ($line->pack_size) · {{ $line->pack_size }}@endif · {{ $line->unit }}</div>
                                </td>
                                @foreach ([[$line->qty, $line->free_qty], [$line->cancelled_qty, $line->cancelled_free_qty], [$line->dispatched_qty, $line->dispatched_free_qty], [$line->returned_qty, $line->returned_free_qty], [$line->pendingQty(), $line->pendingFreeQty()], [$line->billed_qty, $line->billed_free_qty]] as [$paid, $free])
                                    <td class="text-right whitespace-nowrap tabular-nums">{{ $paid }}@if ($free)<span class="text-xs text-slate-500"> + {{ $free }} free</span>@endif</td>
                                @endforeach
                                <td class="text-right tabular-nums">{{ Money::inr($line->rate) }}</td>
                                <td class="text-right tabular-nums">{{ (float) $line->discount_percent ? rtrim(rtrim($line->discount_percent, '0'), '.').'%' : '—' }}</td>
                                <td class="text-right tabular-nums">{{ rtrim(rtrim($line->gst_rate, '0'), '.') }}%</td>
                                <td class="text-right tabular-nums">
                                    {{ Money::inr($line->net_amount) }}
                                    @if ($line->cancelled_qty)<div class="text-xs text-slate-400 line-through">{{ Money::inr($line->line_total) }}</div>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <dl class="ml-auto grid max-w-sm grid-cols-2 gap-y-1 border-t border-slate-100 px-5 py-4 text-sm">
                    <dt class="text-slate-500">Gross</dt><dd class="text-right tabular-nums">{{ Money::inr($order->gross_total) }}</dd>
                    <dt class="text-slate-500">Discount</dt><dd class="text-right tabular-nums">− {{ Money::inr($order->discount_total) }}</dd>
                    <dt class="text-slate-500">Taxable</dt><dd class="text-right tabular-nums">{{ Money::inr($order->taxable_total) }}</dd>
                    <dt class="text-slate-500">GST</dt><dd class="text-right tabular-nums">{{ Money::inr($order->tax_total) }}</dd>
                    <dt class="font-medium text-slate-700">Order total</dt><dd class="text-right font-medium tabular-nums">{{ Money::inr($order->grand_total) }}</dd>
                    @if ((float) $order->cancelled_total > 0)
                        <dt class="text-red-700">Cancelled</dt><dd class="text-right tabular-nums text-red-700">− {{ Money::inr($order->cancelled_total) }}</dd>
                    @endif
                    <dt class="font-semibold text-ink-900">Net order value</dt><dd class="text-right font-semibold tabular-nums text-ink-900">{{ Money::inr($order->net_total) }}</dd>
                </dl>
            </section>

            @include('orders.partials.fulfilment')

            @php($cancellations = $order->lines->flatMap(fn ($l) => $l->cancellations->map(fn ($c) => [$l, $c]))->sortByDesc(fn ($pair) => $pair[1]->created_at))
            @if ($cancellations->isNotEmpty())
                <section class="card overflow-x-auto" aria-labelledby="cancel-heading">
                    <h2 id="cancel-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Cancellations</h2>
                    <table class="table">
                        <thead><tr><th>When</th><th>Product</th><th class="text-right">Qty</th><th class="text-right">Value</th><th>Reason</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($cancellations as [$line, $c])
                                <tr>
                                    <td class="whitespace-nowrap text-slate-500">{{ $c->created_at->format('d M Y, h:i A') }}<div class="text-xs">{{ $c->user->name }}</div></td>
                                    <td>{{ $line->product_name }}</td>
                                    <td class="text-right tabular-nums">{{ $c->qty }}@if ($c->free_qty) + {{ $c->free_qty }} free @endif</td>
                                    <td class="text-right tabular-nums">{{ Money::inr($c->amount) }}</td>
                                    <td>{{ $c->reason }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif
        </div>

        <section class="card" aria-labelledby="timeline-heading">
            <h2 id="timeline-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Timeline</h2>
            <ol class="space-y-4 px-5 py-4">
                @foreach ($order->events->reverse() as $event)
                    <li class="relative border-l-2 border-slate-200 pl-4">
                        <span class="absolute top-1 -left-[5px] h-2 w-2 rounded-full bg-brand-500"></span>
                        <p class="text-sm text-slate-900">{{ $event->description }}</p>
                        <p class="text-xs text-slate-500">{{ $event->created_at->format('d M Y, h:i A') }} · {{ $event->user?->name ?? 'System' }}</p>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
</x-layouts.app>
