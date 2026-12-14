<x-layouts.app :title="'Edit '.$order->reference()">
    <x-page-header :title="'Edit '.$order->reference()" subtitle="Products, quantities and rates of a confirmed order are fixed. To reduce an order, cancel quantities." />

    @error('order') <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</div> @enderror

    <form method="POST" action="{{ route('orders.details', $order) }}" class="card card-body max-w-2xl space-y-4">
        @csrf @method('PATCH')
        <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">
        <p class="text-sm text-slate-600">Customer: <strong>{{ $order->customer->firm_name }}</strong> · {{ $order->lines->count() }} products</p>
        <x-input name="expected_dispatch_date" type="date" label="Expected dispatch" :value="$order->expected_dispatch_date?->format('Y-m-d')" :min="$order->order_date->format('Y-m-d')" />
        <x-select name="doctor_id" label="Doctor reference" :options="$doctors" :value="$order->doctor_id" placeholder="— None —" data-searchable="Search doctors…" />
        <x-textarea name="remarks" label="Remarks" :value="$order->remarks" />
        <div class="flex justify-end gap-2">
            <a href="{{ route('orders.show', $order) }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>
</x-layouts.app>
