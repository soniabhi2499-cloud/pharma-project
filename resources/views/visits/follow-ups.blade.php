<x-layouts.app title="Follow-ups">
    <x-page-header title="Follow-ups" subtitle="Next steps set on visits. A later meeting with the same contact closes them automatically." />

    <form method="GET" class="card card-body mb-4 flex flex-wrap items-end gap-3">
        <div class="flex rounded-md border border-slate-300 p-0.5" role="group" aria-label="Period">
            @foreach (['due' => 'Due & overdue', 'week' => 'Next 7 days', 'all' => 'All open'] as $value => $label)
                <a href="{{ route('follow-ups.index', array_filter(['when' => $value, 'type' => $filters['type'] ?? null])) }}"
                    @class(['rounded px-3 py-1.5 text-sm', 'bg-brand-600 text-white' => $filters['when'] === $value, 'text-slate-600 hover:bg-slate-50' => $filters['when'] !== $value])>{{ $label }}</a>
            @endforeach
        </div>
        <input type="hidden" name="when" value="{{ $filters['when'] }}">
        <div class="w-48"><x-select name="type" label="Contact type" :options="$types" :value="$filters['type'] ?? ''" placeholder="All" onchange="this.form.submit()" /></div>
    </form>

    <div class="card divide-y divide-slate-100">
        @forelse ($followUps as $followUp)
            @php($date = $followUp->next_follow_up_date)
            <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-4">
                <div>
                    <p class="text-sm">
                        <span @class(['badge', 'bg-red-50 text-red-700' => $date->lt(today()), 'bg-amber-50 text-amber-700' => $date->isToday(), 'bg-slate-100 text-slate-600' => $date->gt(today())])>
                            {{ $date->lt(today()) ? 'Overdue · ' : ($date->isToday() ? 'Today · ' : '') }}{{ $date->format('d M Y') }}
                        </span>
                    </p>
                    <p class="mt-1 font-medium"><a href="{{ $followUp->contactRoute() }}" class="text-slate-900 hover:underline">{{ $followUp->contactName() }}</a>
                        <span class="text-xs font-normal text-slate-500">{{ $followUp->contactTypeEnum()->label() }}</span></p>
                    <p class="text-xs text-slate-500">
                        From <a href="{{ route('visits.show', $followUp) }}" class="hover:underline">visit of {{ $followUp->visited_at->format('d M Y') }}</a> · {{ $followUp->outcome->label() }}
                        @if ($followUp->notes) · {{ \Illuminate\Support\Str::limit($followUp->notes, 80) }} @endif
                    </p>
                </div>
                @can('visits.manage')
                    @include('visits.partials.follow-up-actions')
                @endcan
            </div>
        @empty
            <p class="px-5 py-10 text-center text-sm text-slate-500">Nothing to follow up in this period.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $followUps->links() }}</div>
</x-layouts.app>
