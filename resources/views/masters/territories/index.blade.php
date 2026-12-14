<x-layouts.app title="Territories">
    <x-page-header title="Territories" subtitle="Areas used to group doctors and customers and to plan visits.">
        <x-list-actions resource="territories" add-label="Add territory" />
    </x-page-header>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-4 sm:items-end">
        <div class="sm:col-span-2"><x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Territory name" /></div>
        <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Archived', 'all' => 'All']" :value="$filters['status'] ?? 'active'" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary">Filter</button>
            @if (array_filter($filters)) <a href="{{ route('territories.index') }}" class="btn btn-secondary">Clear</a> @endif
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Name</th><th>Description</th><th class="text-right">Doctors</th><th class="text-right">Customers</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($territories as $territory)
                    <tr>
                        <td class="font-medium text-slate-900">{{ $territory->name }}</td>
                        <td class="text-slate-500">{{ $territory->description }}</td>
                        <td class="text-right"><a class="text-brand-600 hover:underline" href="{{ route('doctors.index', ['territory_id' => $territory->id]) }}">{{ $territory->doctors_count }}</a></td>
                        <td class="text-right"><a class="text-brand-600 hover:underline" href="{{ route('customers.index', ['territory_id' => $territory->id]) }}">{{ $territory->customers_count }}</a></td>
                        <td><x-status-badge :active="$territory->is_active" /></td>
                        <td class="whitespace-nowrap text-right">
                            @can('masters.manage')
                                <a href="{{ route('territories.edit', $territory) }}" class="btn btn-secondary btn-sm">Edit</a>
                                <x-status-toggle :action="route('territories.status', $territory)" :active="$territory->is_active" :name="$territory->name" class="btn-sm" />
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">No territories yet. Add your first area, e.g. "Indore Central".</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $territories->links() }}</div>
</x-layouts.app>
