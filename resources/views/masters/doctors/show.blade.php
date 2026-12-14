<x-layouts.app :title="$doctor->name">
    <x-page-header :title="$doctor->name" :subtitle="collect([$doctor->code, $doctor->speciality, $doctor->qualification])->filter()->implode(' · ')">
        <x-status-badge :active="$doctor->is_active" />
        @can('tasks.manage')
            <a href="{{ route('tasks.create', ['contact' => 'doctor:'.$doctor->id]) }}" class="btn btn-secondary"><x-icon name="bell" class="h-4 w-4" /> Add reminder</a>
        @endcan
        @can('masters.manage')
            <a href="{{ route('doctors.edit', $doctor) }}" class="btn btn-secondary">Edit</a>
            <x-status-toggle :action="route('doctors.status', $doctor)" :active="$doctor->is_active" :name="$doctor->name" />
        @endcan
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <x-detail label="Clinic / hospital">{{ $doctor->clinic_name }}</x-detail>
                    <x-detail label="Phone">@if ($doctor->phone)<a href="tel:{{ $doctor->phone }}" class="text-brand-700 hover:underline">{{ $doctor->phone }}</a>@endif</x-detail>
                    <x-detail label="Email">{{ $doctor->email }}</x-detail>
                    <div class="sm:col-span-2"><x-detail label="Address">{{ collect([$doctor->address, $doctor->city, $doctor->pincode])->filter()->implode(', ') }}@if ($url = \App\Support\Contacts::directionsUrl($doctor)) · <a href="{{ $url }}" target="_blank" rel="noopener" class="text-brand-700 hover:underline">Directions</a>@endif</x-detail></div>
                    <x-detail label="Territory">{{ $doctor->territory?->name }}</x-detail>
                    <x-detail label="Category">{{ $doctor->category?->label() }}</x-detail>
                    <x-detail label="Visits per month">{{ $doctor->visit_frequency }}</x-detail>
                    <x-detail label="Visiting days">{{ $doctor->visitingDaysLabel() }}</x-detail>
                    <x-detail label="Available">{{ $doctor->visitingTimeLabel() }}</x-detail>
                    <x-detail label="Last visit">{{ $doctor->last_visit_at?->format('d M Y') }}</x-detail>
                    <x-detail label="Next visit">{{ $doctor->next_visit_date?->format('d M Y') }}</x-detail>
                    <div class="sm:col-span-3">
                        <x-detail label="Preferred stockist">@if ($doctor->preferredStockist)<a href="{{ route('customers.show', $doctor->preferredStockist) }}" class="text-brand-700 hover:underline">{{ $doctor->preferredStockist->displayName() }}</a>@endif</x-detail>
                    </div>
                    @if ($doctor->notes)
                        <div class="sm:col-span-3"><x-detail label="Notes"><span class="whitespace-pre-line">{{ $doctor->notes }}</span></x-detail></div>
                    @endif
                </dl>
            </section>

            <x-contact-visits :contact="$doctor" />

            @can('orders.view')<x-contact-orders :contact="$doctor" />@endcan

            <section class="card" aria-labelledby="products-heading">
                <h2 id="products-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Products promoted ({{ $doctor->products->count() }})</h2>
                <ul class="divide-y divide-slate-100">
                    @forelse ($doctor->products as $product)
                        <li class="flex items-center justify-between px-5 py-2.5 text-sm">
                            <a href="{{ route('products.show', $product) }}" class="font-medium text-brand-700 hover:underline">{{ $product->name }}</a>
                            <span class="text-slate-500">{{ $product->code }}@unless ($product->is_active) · archived @endunless</span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">No products mapped. Edit the doctor to choose products.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <x-audit-history :subject="$doctor" />
    </div>
</x-layouts.app>
