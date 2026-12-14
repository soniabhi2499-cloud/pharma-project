<x-layouts.app :title="$product->name">
    <x-page-header :title="$product->name" :subtitle="$product->code.($product->category ? ' · '.$product->category : '')">
        <x-status-badge :active="$product->is_active" />
        @can('masters.manage')
            <a href="{{ route('products.edit', $product) }}" class="btn btn-secondary">Edit</a>
            <x-status-toggle :action="route('products.status', $product)" :active="$product->is_active" :name="$product->name" />
        @endcan
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card card-body">
                <dl class="grid gap-4 sm:grid-cols-3">
                    <div class="sm:col-span-3"><x-detail label="Composition">{{ $product->composition }}</x-detail></div>
                    <x-detail label="Pack">{{ trim($product->pack_size.' '.$product->unit) }}</x-detail>
                    <x-detail label="HSN code">{{ $product->hsn_code }}</x-detail>
                    <x-detail label="Scheme">{{ $product->scheme }}</x-detail>
                    <x-detail label="MRP">₹{{ number_format($product->mrp, 2) }}</x-detail>
                    <x-detail label="Stockist rate (PTS)">₹{{ number_format($product->stockist_rate, 2) }}</x-detail>
                    <x-detail label="Retailer rate (PTR)">₹{{ number_format($product->retailer_rate, 2) }}</x-detail>
                    <x-detail label="GST">{{ $product->gstLabel() }}</x-detail>
                </dl>
            </section>

            <section class="card" aria-labelledby="doctors-heading">
                <h2 id="doctors-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Promoted to doctors ({{ $product->doctors->count() }})</h2>
                <ul class="divide-y divide-slate-100">
                    @forelse ($product->doctors as $doctor)
                        <li class="flex items-center justify-between px-5 py-2.5 text-sm">
                            <a href="{{ route('doctors.show', $doctor) }}" class="font-medium text-brand-700 hover:underline">{{ $doctor->name }}</a>
                            <span class="text-slate-500">{{ $doctor->speciality }}</span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">Not mapped to any doctor yet.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <x-audit-history :subject="$product" />
    </div>
</x-layouts.app>
