<x-layouts.app title="Products">
    <x-page-header title="Products" subtitle="Your product list with current rates. Orders copy these rates when they are booked.">
        <x-list-actions resource="products" import-type="products" add-label="Add product" />
    </x-page-header>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Name, code or composition" />
        <x-select name="category" label="Category" :options="array_combine($categories, $categories)" :value="$filters['category'] ?? ''" placeholder="All categories" />
        <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Archived', 'all' => 'All']" :value="$filters['status'] ?? 'active'" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary">Filter</button>
            @if (array_filter($filters)) <a href="{{ route('products.index') }}" class="btn btn-secondary">Clear</a> @endif
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Product</th><th>Pack</th>
                    <th class="text-right">MRP</th><th class="text-right">Stockist rate</th><th class="text-right">Retailer rate</th>
                    <th class="text-right">GST</th><th>Scheme</th><th>Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($products as $product)
                    <tr>
                        <td>
                            <a href="{{ route('products.show', $product) }}" class="font-medium text-brand-700 hover:underline">{{ $product->name }}</a>
                            <div class="text-xs text-slate-500">{{ $product->code }}@if ($product->composition) · {{ \Illuminate\Support\Str::limit($product->composition, 50) }}@endif</div>
                        </td>
                        <td class="whitespace-nowrap">{{ $product->pack_size }} {{ $product->unit }}</td>
                        <td class="text-right tabular-nums">₹{{ number_format($product->mrp, 2) }}</td>
                        <td class="text-right tabular-nums">₹{{ number_format($product->stockist_rate, 2) }}</td>
                        <td class="text-right tabular-nums">₹{{ number_format($product->retailer_rate, 2) }}</td>
                        <td class="text-right">{{ $product->gstLabel() }}</td>
                        <td>{{ $product->scheme }}</td>
                        <td><x-status-badge :active="$product->is_active" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-slate-500">No products match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $products->links() }}</div>
</x-layouts.app>
