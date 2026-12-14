@php
    $old = $log->old_values ?? [];
    $new = $log->new_values ?? [];
    $fields = array_unique(array_merge(array_keys($old), array_keys($new)));
    $show = fn ($value) => match (true) {
        $value === null => '—',
        is_bool($value) => $value ? 'Yes' : 'No',
        is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
        default => (string) $value,
    };
@endphp
<x-layouts.app title="Audit entry">
    <x-page-header :title="\Illuminate\Support\Str::headline($log->event).' · '.($log->subjectLabel() ?? 'Account')">
        <a href="{{ route('audit.index') }}" class="btn btn-secondary">Back to audit log</a>
    </x-page-header>

    <div class="card card-body mb-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
        <div><p class="text-slate-500">When</p><p class="font-medium">{{ $log->created_at->format('d M Y, h:i:s A') }}</p></div>
        <div><p class="text-slate-500">User</p><p class="font-medium">{{ $log->user?->name ?? 'System' }}</p></div>
        <div><p class="text-slate-500">Record</p><p class="font-medium">{{ $log->subjectLabel() ?? '—' }}@if ($log->auditable_id) #{{ $log->auditable_id }}@endif</p></div>
        <div><p class="text-slate-500">IP address</p><p class="font-medium">{{ $log->ip_address ?? '—' }}</p></div>
        @if ($log->description)
            <div class="sm:col-span-2 lg:col-span-4"><p class="text-slate-500">Note</p><p class="font-medium">{{ $log->description }}</p></div>
        @endif
    </div>

    @if ($fields)
        <div class="card overflow-x-auto">
            <table class="table">
                <thead>
                    <tr><th>Field</th><th>Before</th><th>After</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($fields as $field)
                        <tr>
                            <td class="font-medium text-slate-900">{{ \Illuminate\Support\Str::headline($field) }}</td>
                            <td class="break-all text-slate-500">{{ $show($old[$field] ?? null) }}</td>
                            <td class="break-all">{{ $show($new[$field] ?? null) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.app>
