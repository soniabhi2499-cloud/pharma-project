<div class="mt-3 flex flex-wrap items-center gap-2">
    <a href="{{ route('visits.create', ['contact' => $followUp->contactKey()]) }}" class="btn btn-primary btn-sm">Log visit</a>
    <form method="POST" action="{{ route('follow-ups.update', $followUp) }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="action" value="done">
        <button type="submit" class="btn btn-secondary btn-sm">Mark done</button>
    </form>
    <form method="POST" action="{{ route('follow-ups.update', $followUp) }}" class="flex items-center gap-1">
        @csrf
        @method('PATCH')
        <input type="hidden" name="action" value="reschedule">
        <input type="date" name="date" min="{{ today()->format('Y-m-d') }}" required class="form-input w-auto py-1 text-xs" aria-label="New follow-up date">
        <button type="submit" class="btn btn-secondary btn-sm">Move</button>
    </form>
</div>
