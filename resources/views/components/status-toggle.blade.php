@props(['action', 'active', 'name'])
<form method="POST" action="{{ $action }}" class="inline"
    data-confirm="{{ $active ? "Archive {$name}? It will be hidden from lists and selections, but its history is kept." : "Restore {$name}?" }}">
    @csrf
    @method('PATCH')
    <button type="submit" {{ $attributes->class(['btn btn-secondary']) }}>{{ $active ? 'Archive' : 'Restore' }}</button>
</form>
