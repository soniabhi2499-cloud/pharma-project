<x-layouts.app title="Doctors">
    <x-page-header title="Doctors" subtitle="Doctors you visit to promote products.">
        <x-list-actions resource="doctors" import-type="doctors" add-label="Add doctor" />
    </x-page-header>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-6 lg:items-end">
        <div class="sm:col-span-3 lg:col-span-2"><x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Name, code, clinic, phone, city" /></div>
        <x-select name="speciality" label="Speciality" :options="array_combine($specialities, $specialities)" :value="$filters['speciality'] ?? ''" placeholder="All" />
        <x-select name="category" label="Category" :options="$categories" :value="$filters['category'] ?? ''" placeholder="All" />
        <x-select name="territory_id" label="Territory" :options="$territories" :value="$filters['territory_id'] ?? ''" placeholder="All" />
        <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Archived', 'all' => 'All']" :value="$filters['status'] ?? 'active'" />
        <div class="flex gap-2 sm:col-span-3 lg:col-span-6">
            <button type="submit" class="btn btn-secondary">Filter</button>
            @if (array_filter($filters)) <a href="{{ route('doctors.index') }}" class="btn btn-secondary">Clear</a> @endif
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Doctor</th><th>Clinic</th><th>Category</th><th>Territory</th><th>Visits</th><th>Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($doctors as $doctor)
                    <tr>
                        <td>
                            <a href="{{ route('doctors.show', $doctor) }}" class="font-medium text-brand-700 hover:underline">{{ $doctor->name }}</a>
                            <div class="text-xs text-slate-500">{{ $doctor->code }}@if ($doctor->speciality) · {{ $doctor->speciality }}@endif</div>
                        </td>
                        <td>
                            <div>{{ $doctor->clinic_name }}</div>
                            <div class="text-xs text-slate-500">{{ $doctor->city }}</div>
                        </td>
                        <td>{{ $doctor->category?->value ?? '—' }}</td>
                        <td>{{ $doctor->territory?->name ?? '—' }}</td>
                        <td class="text-xs text-slate-600">
                            @if ($doctor->visit_frequency)<div>{{ $doctor->visit_frequency }}× / month</div>@endif
                            <div>{{ $doctor->visitingDaysLabel() }}</div>
                        </td>
                        <td><x-status-badge :active="$doctor->is_active" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">No doctors match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $doctors->links() }}</div>
</x-layouts.app>
