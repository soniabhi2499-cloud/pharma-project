<x-layouts.app :title="$task->exists ? 'Edit reminder' : 'Add reminder'">
    <x-page-header :title="$task->exists ? 'Edit reminder' : 'Add reminder'" subtitle="A reminder shows in Tasks and on the dashboard from its date onwards." />

    <form method="POST" action="{{ $task->exists ? route('tasks.update', $task) : route('tasks.store') }}" class="card card-body max-w-2xl space-y-4">
        @csrf
        @if ($task->exists) @method('PUT') @endif
        <x-input name="title" label="What to do" :value="$task->title" required maxlength="200" placeholder="e.g. Call Dr. Mehta about sample feedback" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="due_date" type="date" label="Remind on" :value="$task->due_date?->toDateString()" required :min="today()->toDateString()" />
            <x-select name="assigned_to" label="For" :options="$users" :value="$task->assigned_to" placeholder="Whole team" />
        </div>
        <x-select name="contact" label="Doctor or customer (optional)" :options="$contacts" :value="old('contact', $contactKey)" placeholder="— None —" data-searchable="Search by name or city…" />
        <x-textarea name="notes" label="Notes" :value="$task->notes" rows="3" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">{{ $task->exists ? 'Save' : 'Add reminder' }}</button>
            <a href="{{ route('tasks.index') }}" class="btn btn-secondary">Back</a>
        </div>
    </form>
</x-layouts.app>
