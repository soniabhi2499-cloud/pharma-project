{{-- Import / Export / Add buttons for a master list. --}}
@props(['resource', 'importType' => null, 'addLabel'])
@can('masters.import')
    @if ($importType)
        <a href="{{ route('import.show', $importType) }}" class="btn btn-secondary"><x-icon name="upload" class="h-4 w-4" /> Import</a>
    @endif
@endcan
@if (\Illuminate\Support\Facades\Route::has($resource.'.export'))
    <a href="{{ route($resource.'.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="h-4 w-4" /> Export</a>
@endif
@can('masters.manage')
    <a href="{{ route($resource.'.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> {{ $addLabel }}</a>
@endcan
