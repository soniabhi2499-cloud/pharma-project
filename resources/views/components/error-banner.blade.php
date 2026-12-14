@props(['keys' => []])
{{-- Shows errors that belong to the whole record (not a single field), e.g. "order", "invoice". --}}
@foreach ($keys as $key)
    @error($key) <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</div> @enderror
@endforeach
