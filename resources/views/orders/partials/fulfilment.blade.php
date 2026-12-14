@php use App\Support\Money; @endphp
@canany(['fulfilment.view'])
    @if ($order->dispatches->isNotEmpty() || $order->invoices->isNotEmpty() || $order->returns->isNotEmpty())
        <section class="card overflow-x-auto" aria-labelledby="fulfilment-heading">
            <h2 id="fulfilment-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Dispatches, invoices and returns</h2>
            <table class="table">
                <thead><tr><th>Document</th><th>Date</th><th>Details</th><th class="text-right">Value</th><th>Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($order->dispatches as $d)
                        <tr>
                            <td class="whitespace-nowrap"><span class="text-xs text-slate-500">Dispatch</span><br><a href="{{ route('dispatches.show', $d) }}" class="font-medium text-brand-700 hover:underline">{{ $d->dispatch_number }}</a></td>
                            <td class="whitespace-nowrap">{{ $d->dispatch_date->format('d M Y') }}</td>
                            <td class="text-sm">{{ collect([$d->transporter, $d->reference ? 'Ref '.$d->reference : null])->filter()->implode(' · ') ?: '—' }}
                                @if ($d->delivered_on)<div class="text-xs text-slate-500">Delivered {{ $d->delivered_on->format('d M Y') }}</div>@elseif ($d->isDeliveryOverdue())<div class="text-xs text-red-700">Delivery overdue</div>@endif</td>
                            <td class="text-right tabular-nums">{{ Money::inr($d->value) }}</td>
                            <td><span class="badge {{ $d->status->badgeClasses() }}">{{ $d->status->label() }}</span></td>
                        </tr>
                    @endforeach
                    @foreach ($order->invoices as $i)
                        @php($state = $i->paymentState())
                        <tr>
                            <td class="whitespace-nowrap"><span class="text-xs text-slate-500">Invoice</span><br><a href="{{ route('invoices.show', $i) }}" class="font-medium text-brand-700 hover:underline">{{ $i->invoice_number }}</a></td>
                            <td class="whitespace-nowrap">{{ $i->invoice_date->format('d M Y') }}</td>
                            <td class="text-sm">Due {{ $i->due_date->format('d M Y') }}@if ($i->isActive()) · balance {{ Money::inr($i->balance) }}@endif</td>
                            <td class="text-right tabular-nums">{{ Money::inr($i->total) }}</td>
                            <td>@if ($state)<span class="badge {{ $state->badgeClasses() }}">{{ $state->label() }}</span>@else<span class="badge bg-red-50 text-red-700">Cancelled</span>@endif</td>
                        </tr>
                    @endforeach
                    @foreach ($order->returns as $r)
                        <tr>
                            <td class="whitespace-nowrap"><span class="text-xs text-slate-500">Return</span><br><a href="{{ route('returns.show', $r) }}" class="font-medium text-brand-700 hover:underline">{{ $r->return_number }}</a></td>
                            <td class="whitespace-nowrap">{{ $r->return_date->format('d M Y') }}</td>
                            <td class="text-sm">{{ $r->reason->label() }}@if ($r->replacement) · replacement agreed @endif</td>
                            <td class="text-right tabular-nums">{{ Money::inr($r->value) }}</td>
                            <td>@if ($r->isActive())<span class="badge bg-emerald-50 text-emerald-700">Active</span>@else<span class="badge bg-red-50 text-red-700">Cancelled</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
@endcanany
