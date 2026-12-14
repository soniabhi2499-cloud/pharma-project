@php
    use App\Enums\DispatchStatus;
    use App\Support\Money;
    $tabs = ['all' => 'All'] + DispatchStatus::options() + ['overdue' => 'Delivery overdue'];
@endphp
<x-layouts.app title="Dispatches">
    <x-page-header title="Dispatches" subtitle="Goods sent against confirmed orders. Record a dispatch from the order page." />

    <nav class="scroll-x mb-4" aria-label="Dispatch status">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('dispatches.index', array_merge(request()->except('page', 'status'), ['status' => $key])) }}"
                @class(['chip', 'chip-active' => $filters['status'] === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Dispatch, order, LR no. or customer" />
        <x-select name="customer_id" label="Customer" :options="$customers" :value="$filters['customer_id'] ?? ''" placeholder="All customers" />
        <x-input name="from" type="date" label="From" :value="$filters['from'] ?? ''" />
        <x-input name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary">Filter</button>
            <a href="{{ route('dispatches.index') }}" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <p class="mb-2 text-sm text-slate-600">Dispatched value for these filters (reversed excluded): <strong class="tabular-nums">{{ Money::inr($totalValue) }}</strong></p>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Dispatch</th><th>Order</th><th>Customer</th><th>Transport</th><th class="text-right">Value</th><th>Delivery</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($dispatches as $dispatch)
                    <tr>
                        <td class="whitespace-nowrap">
                            <a href="{{ route('dispatches.show', $dispatch) }}" class="font-medium text-brand-700 hover:underline">{{ $dispatch->dispatch_number }}</a>
                            <div class="text-xs text-slate-500">{{ $dispatch->dispatch_date->format('d M Y') }}</div>
                        </td>
                        <td class="whitespace-nowrap"><a href="{{ route('orders.show', $dispatch->order_id) }}" class="text-brand-700 hover:underline">{{ $dispatch->order->order_number }}</a></td>
                        <td>{{ $dispatch->customer->firm_name }}</td>
                        <td class="text-sm">{{ $dispatch->transporter ?? '—' }}@if ($dispatch->reference)<div class="text-xs text-slate-500">Ref {{ $dispatch->reference }}</div>@endif</td>
                        <td class="text-right tabular-nums">{{ Money::inr($dispatch->value) }}</td>
                        <td class="whitespace-nowrap text-sm">
                            @if ($dispatch->delivered_on)
                                {{ $dispatch->delivered_on->format('d M Y') }}
                            @elseif ($dispatch->expected_delivery_date)
                                Expected {{ $dispatch->expected_delivery_date->format('d M Y') }}
                                @if ($dispatch->isDeliveryOverdue())<span class="badge bg-red-50 text-red-700">Overdue</span>@endif
                            @else — @endif
                        </td>
                        <td><span class="badge {{ $dispatch->status->badgeClasses() }}">{{ $dispatch->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">No dispatches match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $dispatches->links() }}</div>
</x-layouts.app>
