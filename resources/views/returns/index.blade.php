@php use App\Support\Money; $tabs = ['all' => 'All', 'active' => 'Active', 'replacement' => 'Replacement agreed', 'cancelled' => 'Cancelled']; @endphp
<x-layouts.app title="Returns">
    <x-page-header title="Returns" subtitle="Goods sent back by customers, against the invoice or order they came from.">
        @can('fulfilment.manage')
            <a href="{{ route('returns.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Log return</a>
        @endcan
    </x-page-header>

    <nav class="scroll-x mb-4" aria-label="Return status">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('returns.index', array_merge(request()->except('page', 'status'), ['status' => $key])) }}"
                @class(['chip', 'chip-active' => $filters['status'] === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Return, invoice no. or customer" />
        <x-select name="customer_id" label="Customer" :options="$customers" :value="$filters['customer_id'] ?? ''" placeholder="All customers" />
        <x-input name="from" type="date" label="From" :value="$filters['from'] ?? ''" />
        <x-input name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        <div class="flex gap-2"><button type="submit" class="btn btn-secondary">Filter</button><a href="{{ route('returns.index') }}" class="btn btn-secondary">Reset</a></div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Return</th><th>Customer</th><th>Against</th><th>Reason</th><th class="text-right">Value</th><th>Credit note</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($returns as $return)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('returns.show', $return) }}" class="font-medium text-brand-700 hover:underline">{{ $return->return_number }}</a><div class="text-xs text-slate-500">{{ $return->return_date->format('d M Y') }}</div></td>
                        <td>{{ $return->customer->firm_name }}</td>
                        <td class="whitespace-nowrap text-sm">{{ $return->invoice ? 'Inv '.$return->invoice->invoice_number : 'Order '.$return->order?->order_number }}</td>
                        <td class="text-sm">{{ $return->reason->label() }}@if ($return->replacement)<div class="text-xs text-amber-700">Replacement agreed</div>@endif</td>
                        <td class="text-right tabular-nums">{{ Money::inr($return->value) }}</td>
                        <td class="text-sm">{{ $return->credit_notes_count ? 'Recorded' : '—' }}</td>
                        <td>@if ($return->isActive())<span class="badge bg-emerald-50 text-emerald-700">Active</span>@else<span class="badge bg-red-50 text-red-700">Cancelled</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">No returns match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $returns->links() }}</div>
</x-layouts.app>
