<x-layouts.app :title="$target->exists ? 'Edit target' : 'Add target'">
    <x-page-header :title="$target->exists ? 'Edit target' : 'Add target'" subtitle="Set any of the targets below. Leave a box empty for no target on it." />

    <form method="POST" action="{{ $target->exists ? route('targets.update', $target) : route('targets.store') }}" class="card card-body max-w-4xl space-y-5">
        @csrf
        @if ($target->exists) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-select name="user_id" label="For" :options="$users" :value="$target->user_id" placeholder="Whole team (everyone together)" />
            <x-input name="month" type="month" label="Month" :value="$target->month?->format('Y-m')" required />
        </div>
        <div class="grid gap-4 sm:grid-cols-3">
            <x-input name="order_value" type="number" step="0.01" min="0" label="Orders booked (₹)" :value="$target->order_value" hint="Net value of orders, after cancellations." />
            <x-input name="collection_value" type="number" step="0.01" min="0" label="Collections (₹)" :value="$target->collection_value" hint="Receipts recorded, reversals excluded." />
            <x-input name="meetings" type="number" min="0" label="Meetings" :value="$target->meetings" hint="Visits where the contact was met." />
        </div>

        <div id="target-products" data-rows>
            <p class="form-label">Product targets <span class="font-normal text-slate-500">(optional: units, value, or both)</span></p>
            <div data-row-list class="space-y-2">
                @foreach ($rows as $i => $row)
                    @include('targets.partials.product-row', ['index' => $i, 'row' => $row])
                @endforeach
            </div>
            <template data-row-template>
                @include('targets.partials.product-row', ['index' => '__INDEX__', 'row' => []])
            </template>
            <button type="button" class="btn btn-secondary mt-2" data-add-row="target-products"><x-icon name="plus" class="h-4 w-4" /> Add product</button>
        </div>

        <x-textarea name="notes" label="Notes" :value="$target->notes" rows="2" />

        <div class="flex gap-2 border-t border-slate-100 pt-4">
            <button type="submit" class="btn btn-primary">Save target</button>
            <a href="{{ route('targets.index', ['month' => $target->month?->format('Y-m')]) }}" class="btn btn-secondary">Back</a>
        </div>
    </form>
</x-layouts.app>
