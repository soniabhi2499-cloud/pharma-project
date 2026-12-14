@props(['subject', 'limit' => 15])
@php
    $logs = \App\Models\AuditLog::query()
        ->where('auditable_type', $subject->getMorphClass())
        ->where('auditable_id', $subject->getKey())
        ->with('user:id,name')
        ->latest('id')
        ->limit($limit)
        ->get();
    $canOpen = auth()->user()->can('audit.view');
@endphp
<section class="card" aria-labelledby="history-heading">
    <h2 id="history-heading" class="border-b border-slate-100 px-5 py-3 font-semibold text-ink-900">Change history</h2>
    <ul class="divide-y divide-slate-100">
        @forelse ($logs as $log)
            <li class="px-5 py-3 text-sm">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <span>
                        <span class="font-medium text-slate-900">{{ \Illuminate\Support\Str::headline($log->event) }}</span>
                        <span class="text-slate-500">by {{ $log->user?->name ?? 'System' }}</span>
                    </span>
                    <span class="text-xs text-slate-500">{{ $log->created_at->format('d M Y, h:i A') }}</span>
                </div>
                @if ($log->event === 'updated' && $log->new_values)
                    <p class="mt-0.5 text-xs text-slate-500">Changed: {{ collect(array_keys($log->new_values))->map(fn ($k) => \Illuminate\Support\Str::headline($k))->implode(', ') }}</p>
                @elseif ($log->event === 'products_mapped')
                    <p class="mt-0.5 text-xs text-slate-500">
                        @if (! empty($log->new_values['added'])) Added: {{ implode(', ', $log->new_values['added']) }}. @endif
                        @if (! empty($log->old_values['removed'])) Removed: {{ implode(', ', $log->old_values['removed']) }}. @endif
                    </p>
                @endif
                @if ($canOpen)
                    <a href="{{ route('audit.show', $log) }}" class="text-xs font-medium text-brand-600 hover:text-brand-700">Details</a>
                @endif
            </li>
        @empty
            <li class="px-5 py-6 text-center text-sm text-slate-500">No changes recorded.</li>
        @endforelse
    </ul>
</section>
