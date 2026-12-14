@php($editing = $product->exists)
<x-layouts.app :title="$editing ? 'Edit product' : 'Add product'">
    <x-page-header :title="$editing ? 'Edit '.$product->name : 'Add product'" />

    <form method="POST" action="{{ $editing ? route('products.update', $product) : route('products.store') }}" class="card card-body max-w-4xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <fieldset class="grid gap-4 sm:grid-cols-3">
            <legend class="mb-2 font-semibold text-ink-900">Product</legend>
            <div class="sm:col-span-2"><x-input name="name" label="Brand name" :value="$product->name" required maxlength="150" /></div>
            <x-input name="code" label="Product code" :value="$product->code" maxlength="30" class="uppercase" :hint="$editing ? null : 'Leave blank to generate (PR-0001).'" />
            <div class="sm:col-span-3"><x-input name="composition" label="Generic composition" :value="$product->composition" placeholder="e.g. Amoxicillin 500 mg + Clavulanic acid 125 mg" /></div>
            <x-input name="category" label="Category" :value="$product->category" list="category-options" placeholder="e.g. Tablet, Syrup" />
            <x-input name="pack_size" label="Pack size" :value="$product->pack_size" placeholder="e.g. 10x10, 100 ml" />
            <x-input name="unit" label="Unit" :value="$product->unit" list="unit-options" required />
            <x-input name="hsn_code" label="HSN code" :value="$product->hsn_code" inputmode="numeric" maxlength="8" />
            <x-input name="scheme" label="Scheme" :value="$product->scheme" placeholder="e.g. 10+1" />
        </fieldset>

        <fieldset class="grid gap-4 sm:grid-cols-4">
            <legend class="mb-2 font-semibold text-ink-900">Rates (₹ per unit)</legend>
            <x-input name="mrp" type="number" step="0.01" min="0" label="MRP" :value="$product->mrp" required />
            <x-input name="stockist_rate" type="number" step="0.01" min="0" label="Stockist rate (PTS)" :value="$product->stockist_rate" required />
            <x-input name="retailer_rate" type="number" step="0.01" min="0" label="Retailer rate (PTR)" :value="$product->retailer_rate" required />
            <x-select name="gst_rate" label="GST" :options="$gstRates" :value="$product->gstValue()" required />
            @if ($editing)
                <p class="form-hint sm:col-span-4">Changing a rate affects new orders only. Orders already booked keep the rates they were booked at.</p>
            @endif
        </fieldset>

        <datalist id="category-options">@foreach ($categories as $category)<option value="{{ $category }}">@endforeach</datalist>
        <datalist id="unit-options">@foreach (\App\Models\Product::UNITS as $unit)<option value="{{ $unit }}">@endforeach</datalist>

        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
            <a href="{{ $editing ? route('products.show', $product) : route('products.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Add product' }}</button>
        </div>
    </form>
</x-layouts.app>
