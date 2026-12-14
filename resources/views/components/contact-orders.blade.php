@props(['contact'])
@php
    $isDoctor = $contact instanceof \App\Models\Doctor;
    $column = $isDoctor ? 'doctor_id' : 'customer_id';
    $orders = \App\Models\Order::where($column, $contact->id)->with($isDoctor ? 'customer:id,firm_name' : 'doctor:id,name')
        ->latest('order_date')->latest('id')->limit(10)->get();
@endphp
<section class="card" aria-labelledby="orders-heading">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-3">
        <h2 id="orders-heading" class="font-semibold text-ink-900">Orders</h2>
        <div class="flex flex-wrap items-center gap-2">
            @if ($orders->isNotEmpty())
                <a href="{{ route('orders.index', [$column => $contact->id]) }}" class="text-sm text-brand-700 hover:underline">All orders</a>
            @endif
            @can('orders.manage')
                @if ($contact->is_active)
                    <a href="{{ route('orders.create', [$isDoctor ? 'doctor' : 'customer' => $contact->id]) }}" class="btn btn-secondary py-1">Book order</a>
                @endif
            @endcan
        </div>
    </div>
    <ul class="divide-y divide-slate-100">
        @forelse ($orders as $order)
            <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-2.5 text-sm">
                <span>
                    <a href="{{ route('orders.show', $order) }}" class="font-medium text-brand-700 hover:underline">{{ $order->reference() }}</a>
                    <span class="text-slate-500">· {{ $order->order_date->format('d M Y') }}@if ($isDoctor) · {{ $order->customer->firm_name }}@elseif ($order->doctor) · Ref: {{ $order->doctor->name }}@endif</span>
                </span>
                <span class="flex items-center gap-2">
                    <span class="tabular-nums">{{ \App\Support\Money::inr($order->net_total) }}</span>
                    <span class="badge {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span>
                </span>
            </li>
        @empty
            <li class="px-5 py-6 text-center text-sm text-slate-500">No orders yet.</li>
        @endforelse
    </ul>
</section>
