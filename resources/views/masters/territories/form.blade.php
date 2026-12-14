<x-layouts.app :title="$territory->exists ? 'Edit territory' : 'Add territory'">
    <x-page-header :title="$territory->exists ? 'Edit '.$territory->name : 'Add territory'" />

    <form method="POST" action="{{ $territory->exists ? route('territories.update', $territory) : route('territories.store') }}" class="card card-body max-w-xl space-y-4">
        @csrf
        @if ($territory->exists) @method('PUT') @endif
        <x-input name="name" label="Name" :value="$territory->name" required maxlength="100" />
        <x-input name="description" label="Description" :value="$territory->description" hint="e.g. the localities or route this territory covers." />
        <div class="flex justify-end gap-2">
            <a href="{{ route('territories.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $territory->exists ? 'Save changes' : 'Add territory' }}</button>
        </div>
    </form>
</x-layouts.app>
