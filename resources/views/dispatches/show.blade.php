@php use App\Support\Money; use App\Enums\DispatchStatus; @endphp
<x-layouts.app :title="$dispatch->dispatch_number">
    <x-page-header :title="'Dispatch '.$dispatch->dispatch_number" :subtitle="$dispatch->customer->firm_name.' · '.$dispatch->dispatch_date->format('d M Y')">
        <span class="badge {{ $dispatch->status->badgeClasses() }}">{{ $dispatch->status->label() }}</span>
        @can('fulfilment.manage')
            @if ($dispatch->isActive())
                <a href="{{ route('invoices.create', ['dispatch' => $dispatch->id]) }}" class="btn btn-secondary">Record invoice</a>
            @endif
        @endcan
    </x-page-header>

    <x-error-banner :keys="['dispatch']" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <x-detail label="Order"><a href="{{ route('orders.show', $dispatch->order) }}" class="text-brand-700 hover:underline">{{ $dispatch->order->order_number }}</a></x-detail>
                    <x-detail label="Customer"><a href="{{ route('customers.show', $dispatch->customer) }}" class="text-brand-700 hover:underline">{{ $dispatch->customer->firm_name }}</a></x-detail>
                    <x-detail label="Value">{{ Money::inr($dispatch->value) }}</x-detail>
                    <x-detail label="Challan / LR no.">{{ $dispatch->reference }}</x-detail>
                    <x-detail label="Transporter">{{ $dispatch->transporter }}</x-detail>
                    <x-detail label="Tracking no.">{{ $dispatch->tracking_number }}</x-detail>
                    <x-detail label="Expected delivery">
                        {{ $dispatch->expected_delivery_date?->format('d M Y') }}
                        @if ($dispatch->isDeliveryOverdue())<span class="badge bg-red-50 text-red-700">Overdue</span>@endif
                    </x-detail>
                    <x-detail label="Delivered on">{{ $dispatch->delivered_on?->format('d M Y') }}</x-detail>
                    <x-detail label="Recorded by">{{ $dispatch->user->name }}</x-detail>
                    @if ($dispatch->delivery_remarks)<div class="sm:col-span-3"><x-detail label="Delivery remarks">{{ $dispatch->delivery_remarks }}</x-detail></div>@endif
                    @if ($dispatch->remarks)<div class="sm:col-span-3"><x-detail label="Remarks"><span class="whitespace-pre-line">{{ $dispatch->remarks }}</span></x-detail></div>@endif
                    @if ($dispatch->status === DispatchStatus::Reversed)
                        <div class="sm:col-span-3"><x-detail label="Reversed">{{ $dispatch->reversed_at->format('d M Y, h:i A') }} — {{ $dispatch->reversal_reason }}</x-detail></div>
                    @endif
                </dl>
            </section>

            <section class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Product</th><th class="text-right">Qty</th><th class="text-right">Free</th><th class="text-right">Value</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($dispatch->lines as $line)
                            <tr>
                                <td>{{ $line->orderLine->product_name }} <span class="text-xs text-slate-500">{{ $line->orderLine->product_code }}</span></td>
                                <td class="text-right tabular-nums">{{ $line->qty }}</td>
                                <td class="text-right tabular-nums">{{ $line->free_qty ?: '' }}</td>
                                <td class="text-right tabular-nums">{{ Money::inr($line->amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            @if ($dispatch->invoices->isNotEmpty())
                <section class="card">
                    <h2 class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Invoices for this dispatch</h2>
                    <ul class="divide-y divide-slate-100">
                        @foreach ($dispatch->invoices as $invoice)
                            <li class="flex justify-between px-5 py-2.5 text-sm">
                                <a href="{{ route('invoices.show', $invoice) }}" class="font-medium text-brand-700 hover:underline">{{ $invoice->invoice_number }}</a>
                                <span>{{ Money::inr($invoice->total) }} @unless ($invoice->isActive())<span class="badge bg-red-50 text-red-700">Cancelled</span>@endunless</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        @can('fulfilment.manage')
            <div class="space-y-6">
                @if ($dispatch->status === DispatchStatus::InTransit)
                    <form method="POST" action="{{ route('dispatches.deliver', $dispatch) }}" class="card card-body space-y-3">
                        @csrf @method('PATCH')
                        <h2 class="font-semibold text-ink-900">Confirm delivery</h2>
                        <input type="hidden" name="lock_version" value="{{ $dispatch->lock_version }}">
                        <x-input name="delivered_on" type="date" label="Delivered on" :value="today()->format('Y-m-d')" :min="$dispatch->dispatch_date->format('Y-m-d')" :max="today()->format('Y-m-d')" required />
                        <x-input name="delivery_remarks" label="Remarks" maxlength="500" placeholder="e.g. Received by store manager" />
                        <button type="submit" class="btn btn-primary w-full">Mark delivered</button>
                    </form>
                @endif
                @if ($dispatch->isActive())
                    <form method="POST" action="{{ route('dispatches.reverse', $dispatch) }}" class="card card-body space-y-3" data-confirm="Reverse this dispatch? Its quantity will be pending on the order again.">
                        @csrf
                        <h2 class="font-semibold text-ink-900">Reverse dispatch</h2>
                        <p class="text-xs text-slate-500">Only for a dispatch entered by mistake. The record is kept, marked reversed.</p>
                        <input type="hidden" name="lock_version" value="{{ $dispatch->lock_version }}">
                        <x-input name="reason" label="Reason" required maxlength="255" />
                        <button type="submit" class="btn btn-secondary w-full text-red-700">Reverse</button>
                    </form>
                @endif
            </div>
        @endcan
    </div>
</x-layouts.app>
