<x-layouts.app :title="$customer->firm_name">
    <x-page-header :title="$customer->firm_name" :subtitle="$customer->code.' · '.$customer->type->label()">
        <x-status-badge :active="$customer->is_active" />
        @can('tasks.manage')
            <a href="{{ route('tasks.create', ['contact' => 'customer:'.$customer->id]) }}" class="btn btn-secondary"><x-icon name="bell" class="h-4 w-4" /> Add reminder</a>
        @endcan
        @can('masters.manage')
            <a href="{{ route('customers.edit', $customer) }}" class="btn btn-secondary">Edit</a>
            <x-status-toggle :action="route('customers.status', $customer)" :active="$customer->is_active" :name="$customer->firm_name" />
        @endcan
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <x-detail label="Contact person">{{ $customer->contact_person }}</x-detail>
                    <x-detail label="Phone">@if ($customer->phone)<a href="tel:{{ $customer->phone }}" class="text-brand-700 hover:underline">{{ $customer->phone }}</a>@endif{{ $customer->alt_phone ? ' / '.$customer->alt_phone : '' }}</x-detail>
                    <x-detail label="Email">{{ $customer->email }}</x-detail>
                    <div class="sm:col-span-2"><x-detail label="Address">{{ collect([$customer->address, $customer->city, $customer->pincode])->filter()->implode(', ') }}@if ($url = \App\Support\Contacts::directionsUrl($customer)) · <a href="{{ $url }}" target="_blank" rel="noopener" class="text-brand-700 hover:underline">Directions</a>@endif</x-detail></div>
                    <x-detail label="Territory">{{ $customer->territory?->name }}</x-detail>
                    <x-detail label="GSTIN">{{ $customer->gstin }}</x-detail>
                    <x-detail label="Drug licence">{{ $customer->drug_licence_no }}</x-detail>
                    <x-detail label="Credit period">{{ $customer->credit_days }} days</x-detail>
                    <x-detail label="Last visit">{{ $customer->last_visit_at?->format('d M Y') }}</x-detail>
                    @if ($customer->notes)
                        <div class="sm:col-span-3"><x-detail label="Notes"><span class="whitespace-pre-line">{{ $customer->notes }}</span></x-detail></div>
                    @endif
                </dl>
            </section>

            <x-contact-visits :contact="$customer" />

            @can('orders.view')<x-contact-orders :contact="$customer" />@endcan

            @can('fulfilment.view')<x-contact-invoices :customer="$customer" />@endcan

            <section class="card" aria-labelledby="doctors-heading">
                <h2 id="doctors-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Doctors linked to this stockist</h2>
                <ul class="divide-y divide-slate-100">
                    @forelse ($customer->doctors as $doctor)
                        <li class="flex items-center justify-between px-5 py-2.5 text-sm">
                            <a href="{{ route('doctors.show', $doctor) }}" class="font-medium text-brand-700 hover:underline">{{ $doctor->name }}</a>
                            <span class="text-slate-500">{{ $doctor->speciality }}</span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">No doctors name this customer as their preferred stockist.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <x-audit-history :subject="$customer" />
    </div>
</x-layouts.app>
