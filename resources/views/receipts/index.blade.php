@php use App\Support\Money; $tabs = ['all' => 'All', 'active' => 'Active', 'advance' => 'With advance', 'reversed' => 'Reversed']; @endphp
<x-layouts.app title="Receipts">
    <x-page-header title="Receipts" subtitle="Collections from customers and how they were applied.">
        @can('payments.manage')
            <a href="{{ route('receipts.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Record receipt</a>
        @endcan
    </x-page-header>

    <div class="stagger mb-5 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2">
        <div class="card card-body"><p class="text-sm text-slate-500">Collected (reversed excluded)</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($collected) }}</p></div>
        <a href="{{ route('receipts.index', array_merge(request()->except('page', 'status'), ['status' => 'advance'])) }}" class="card card-body block"><p class="text-sm text-slate-500">Unapplied advances</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($advance) }}</p></a>
    </div>

    <nav class="scroll-x mb-4" aria-label="Receipt status">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('receipts.index', array_merge(request()->except('page', 'status'), ['status' => $key])) }}"
                @class(['chip', 'chip-active' => $filters['status'] === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6 lg:items-end">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Receipt, reference or customer" />
        <x-select name="customer_id" label="Customer" :options="$customers" :value="$filters['customer_id'] ?? ''" placeholder="All customers" />
        <x-select name="mode" label="Mode" :options="$modes" :value="$filters['mode'] ?? ''" placeholder="All modes" />
        <x-input name="from" type="date" label="From" :value="$filters['from'] ?? ''" />
        <x-input name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        <div class="flex gap-2"><button type="submit" class="btn btn-secondary">Filter</button><a href="{{ route('receipts.index') }}" class="btn btn-secondary">Reset</a></div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Receipt</th><th>Customer</th><th>Mode</th><th class="text-right">Amount</th><th class="text-right">Allocated</th><th class="text-right">Advance</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($receipts as $receipt)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('receipts.show', $receipt) }}" class="font-medium text-brand-700 hover:underline">{{ $receipt->receipt_number }}</a><div class="text-xs text-slate-500">{{ $receipt->receipt_date->format('d M Y') }}</div></td>
                        <td>{{ $receipt->customer->firm_name }}</td>
                        <td class="text-sm">{{ $receipt->mode->shortLabel() }}@if ($receipt->reference)<div class="text-xs text-slate-500">{{ $receipt->reference }}</div>@endif</td>
                        <td class="text-right tabular-nums">{{ Money::inr($receipt->amount) }}</td>
                        <td class="text-right tabular-nums">{{ Money::inr($receipt->allocated_amount) }}</td>
                        <td class="text-right tabular-nums">{{ (float) $receipt->unallocated_amount ? Money::inr($receipt->unallocated_amount) : '—' }}</td>
                        <td>@if ($receipt->isActive())<span class="badge bg-emerald-50 text-emerald-700">Active</span>@else<span class="badge bg-red-50 text-red-700">Reversed</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">No receipts match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $receipts->links() }}</div>
</x-layouts.app>
