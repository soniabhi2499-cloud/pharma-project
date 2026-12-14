@php
    $prev = $start->copy()->subWeek()->toDateString();
    $next = $start->copy()->addWeek()->toDateString();
    $userQuery = $owner->is(auth()->user()) ? [] : ['user_id' => $owner->id];
@endphp
<x-layouts.app title="Beat plan">
    <x-page-header title="Beat plan" :subtitle="'Week of '.$start->format('d M Y').($owner->is(auth()->user()) ? '' : ' · '.$owner->name)">
        <a href="{{ route('beat-plans.index', ['week' => $prev] + $userQuery) }}" class="btn btn-secondary">← Previous</a>
        <a href="{{ route('beat-plans.index', $userQuery) }}" class="btn btn-secondary">This week</a>
        <a href="{{ route('beat-plans.index', ['week' => $next] + $userQuery) }}" class="btn btn-secondary">Next →</a>
    </x-page-header>

    @if (count($users) > 1)
        <form method="GET" class="mb-4 flex items-end gap-2">
            <input type="hidden" name="week" value="{{ $start->toDateString() }}">
            <div class="w-56"><x-select name="user_id" label="Executive" :options="$users" :value="$owner->id" onchange="this.form.submit()" /></div>
        </form>
    @endif

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Day</th><th>Area</th>
                    <th class="text-right">Planned</th><th class="text-right">Completed</th><th class="text-right">Missed</th>
                    <th class="text-right">Rescheduled</th><th class="text-right">Pending</th><th class="text-right">Unplanned visits</th>
                    <th><span class="sr-only">Open</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($days as $day)
                    @php($c = $day['counts'])
                    <tr @class(['bg-brand-50/50' => $day['date']->isToday()])>
                        <td class="whitespace-nowrap font-medium text-slate-900">
                            {{ $day['date']->format('D, d M') }}
                            @if ($day['date']->isToday()) <span class="badge bg-brand-100 text-brand-700">Today</span> @endif
                        </td>
                        <td>{{ $day['plan']?->territory?->name ?? '—' }}</td>
                        <td class="text-right tabular-nums">{{ $c['planned_total'] ?: '—' }}</td>
                        <td class="text-right tabular-nums text-emerald-700">{{ $c['completed'] ?: '' }}</td>
                        <td class="text-right tabular-nums text-red-700">{{ $c['missed'] ?: '' }}</td>
                        <td class="text-right tabular-nums text-amber-700">{{ $c['rescheduled'] ?: '' }}</td>
                        <td class="text-right tabular-nums">{{ $c['planned'] ?: '' }}</td>
                        <td class="text-right tabular-nums">{{ $day['unplanned'] ?: '' }}</td>
                        <td class="text-right">
                            <a href="{{ route('beat-plans.show', ['date' => $day['date']->toDateString()] + $userQuery) }}" class="btn btn-secondary btn-sm">
                                {{ $day['plan'] ? 'Open' : 'Plan' }}
                            </a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">Pending = still planned, not yet visited, missed or moved. Unplanned visits are visits logged that day without a plan entry.</p>
</x-layouts.app>
