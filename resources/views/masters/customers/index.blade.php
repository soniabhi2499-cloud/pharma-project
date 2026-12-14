<x-layouts.app title="Stockists & Chemists">
    <x-page-header title="Stockists & Chemists" subtitle="Customers who buy from you. Orders, invoices and payments are booked against them.">
        <x-list-actions resource="customers" import-type="customers" add-label="Add customer" />
    </x-page-header>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Firm, code, contact, phone, city, GSTIN" />
        <x-select name="type" label="Type" :options="$types" :value="$filters['type'] ?? ''" placeholder="All types" />
        <x-select name="territory_id" label="Territory" :options="$territories" :value="$filters['territory_id'] ?? ''" placeholder="All territories" />
        <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Archived', 'all' => 'All']" :value="$filters['status'] ?? 'active'" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary">Filter</button>
            @if (array_filter($filters)) <a href="{{ route('customers.index') }}" class="btn btn-secondary">Clear</a> @endif
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Firm</th><th>Type</th><th>Contact</th><th>Territory</th><th class="text-right">Credit</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($customers as $customer)
                    <tr>
                        <td>
                            <a href="{{ route('customers.show', $customer) }}" class="font-medium text-brand-700 hover:underline">{{ $customer->firm_name }}</a>
                            <div class="text-xs text-slate-500">{{ $customer->code }}@if ($customer->city) · {{ $customer->city }}@endif</div>
                        </td>
                        <td>{{ $customer->type->label() }}</td>
                        <td>
                            <div>{{ $customer->contact_person }}</div>
                            @if ($customer->phone)<a href="tel:{{ $customer->phone }}" class="text-xs text-slate-500 hover:text-brand-600">{{ $customer->phone }}</a>@endif
                        </td>
                        <td>{{ $customer->territory?->name ?? '—' }}</td>
                        <td class="text-right whitespace-nowrap">{{ $customer->credit_days }} days</td>
                        <td><x-status-badge :active="$customer->is_active" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">No customers match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $customers->links() }}</div>
</x-layouts.app>
