@php
    use App\Enums\OrderStatus;
    use App\Support\Money;
    $tabs = ['all' => 'All', 'open' => 'Open'] + OrderStatus::options();
    $countFor = fn ($key) => match ($key) {
        'all' => $statusCounts->sum(),
        'open' => ($statusCounts[OrderStatus::Confirmed->value] ?? 0) + ($statusCounts[OrderStatus::PartiallyDispatched->value] ?? 0),
        default => $statusCounts[$key] ?? 0,
    };
@endphp
<x-layouts.app title="Orders">
    <x-page-header title="Orders" subtitle="Orders booked against stockists and chemists.">
        @can('orders.manage')
            <a href="{{ route('orders.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> New order</a>
        @endcan
    </x-page-header>

    <div class="stagger grid-cols-2 mb-4 grid gap-3 sm:gap-4 sm:grid-cols-2">
        <div class="card card-body">
            <p class="text-sm text-slate-500">Booked value (net of cancellations)</p>
            <p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl text-ink-900 tabular-nums">{{ Money::inr($bookedNet) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $bookedCount }} confirmed orders for these filters, drafts excluded</p>
        </div>
        <a href="{{ route('orders.index', ['status' => 'open']) }}" class="card card-body block">
            <p class="text-sm text-slate-500">Open orders</p>
            <p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl text-ink-900 tabular-nums">{{ $countFor('open') }}</p>
            <p class="mt-1 text-xs text-slate-500">Confirmed, waiting for dispatch</p>
        </a>
    </div>

    <nav class="scroll-x mb-4" aria-label="Order status">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('orders.index', array_merge(request()->except('page', 'status'), ['status' => $key])) }}"
                @class(['chip', 'chip-active' => $filters['status'] === $key])>
                {{ $label }} <span class="opacity-70">{{ $countFor($key) }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Order no. or customer" />
        <x-select name="customer_id" label="Customer" :options="$customers" :value="$filters['customer_id'] ?? ''" placeholder="All customers" />
        <x-input name="from" type="date" label="From" :value="$filters['from'] ?? ''" />
        <x-input name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary">Filter</button>
            <a href="{{ route('orders.index') }}" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Order</th><th>Customer</th><th class="text-right">Lines</th><th class="text-right">Net value</th><th>Expected dispatch</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($orders as $order)
                    <tr>
                        <td class="whitespace-nowrap">
                            <a href="{{ route('orders.show', $order) }}" class="font-medium text-brand-700 hover:underline">{{ $order->reference() }}</a>
                            <div class="text-xs text-slate-500">{{ $order->order_date->format('d M Y') }}</div>
                        </td>
                        <td>
                            {{ $order->customer->firm_name }}
                            @if ($order->doctor)<div class="text-xs text-slate-500">Ref: {{ $order->doctor->name }}</div>@endif
                        </td>
                        <td class="text-right tabular-nums">{{ $order->lines_count }}</td>
                        <td class="text-right tabular-nums">
                            {{ Money::inr($order->net_total) }}
                            @if ((float) $order->cancelled_total > 0)<div class="text-xs text-slate-400 line-through">{{ Money::inr($order->grand_total) }}</div>@endif
                        </td>
                        <td class="whitespace-nowrap">
                            {{ $order->expected_dispatch_date?->format('d M Y') ?? '—' }}
                            @if ($order->isDispatchOverdue())<span class="badge bg-red-50 text-red-700">Overdue</span>@endif
                        </td>
                        <td><span class="badge {{ $order->status->badgeClasses() }}">{{ $order->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">No orders match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $orders->links() }}</div>
</x-layouts.app>
