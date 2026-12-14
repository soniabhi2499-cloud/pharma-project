<x-layouts.app title="Audit log">
    <x-page-header title="Audit log" subtitle="Every change, sign-in and role update in this workspace." />

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-6 lg:items-end">
        <x-select name="event" label="Event" :options="collect($events)->mapWithKeys(fn ($e) => [$e => \Illuminate\Support\Str::headline($e)])" :value="$filters['event'] ?? ''" placeholder="All events" />
        <x-select name="type" label="Record" :options="$types->mapWithKeys(fn ($t) => [$t => \Illuminate\Support\Str::headline($t)])" :value="$filters['type'] ?? ''" placeholder="All records" />
        <x-select name="user_id" label="User" :options="$users" :value="$filters['user_id'] ?? ''" placeholder="All users" />
        <x-input name="from" type="date" label="From" :value="$filters['from'] ?? ''" />
        <x-input name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary">Filter</button>
            @if (array_filter($filters))
                <a href="{{ route('audit.index') }}" class="btn btn-secondary">Clear</a>
            @endif
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>When</th>
                    <th>User</th>
                    <th>Event</th>
                    <th>Record</th>
                    <th>Changed fields</th>
                    <th><span class="sr-only">Details</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap text-slate-500">{{ $log->created_at->format('d M Y, h:i A') }}</td>
                        <td>{{ $log->user?->name ?? 'System' }}</td>
                        <td><span class="badge bg-slate-100 text-slate-700">{{ \Illuminate\Support\Str::headline($log->event) }}</span></td>
                        <td>{{ $log->subjectLabel() }}@if ($log->auditable_id) #{{ $log->auditable_id }}@endif</td>
                        <td class="text-slate-500">{{ \Illuminate\Support\Str::limit(implode(', ', array_keys($log->new_values ?? $log->old_values ?? [])), 60) ?: '—' }}</td>
                        <td class="text-right"><a href="{{ route('audit.show', $log) }}" class="btn btn-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center text-slate-500">No audit entries match these filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $logs->links() }}</div>
</x-layouts.app>
