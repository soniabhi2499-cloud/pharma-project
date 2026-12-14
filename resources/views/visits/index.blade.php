<x-layouts.app title="Visits (DCR)">
    <x-page-header title="Visits · Daily call report" :subtitle="\Illuminate\Support\Carbon::parse($filters['from'])->format('d M Y').' – '.\Illuminate\Support\Carbon::parse($filters['to'])->format('d M Y')">
        @can('visits.manage')
            <a href="{{ route('visits.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Log visit</a>
        @endcan
    </x-page-header>

    <div class="stagger mb-5 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card card-body">
            <p class="text-sm text-slate-500">Meetings</p>
            <p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl text-ink-900 tabular-nums">{{ $summary['meetings'] }}</p>
            <p class="mt-1 text-xs text-slate-500">
                @foreach ($summary['by_type'] as $label => $count){{ $label }}s {{ $count }}@if (! $loop->last) · @endif @endforeach
            </p>
        </div>
        <div class="card card-body">
            <p class="text-sm text-slate-500">Unique contacts met</p>
            <p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl text-ink-900 tabular-nums">{{ $summary['unique_contacts'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Doctors {{ $summary['unique_doctors'] }}</p>
        </div>
        <div class="card card-body">
            <p class="text-sm text-slate-500">Not met (attempts)</p>
            <p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl text-ink-900 tabular-nums">{{ $summary['attempts'] }}</p>
            <p class="mt-1 text-xs text-slate-500">Not counted as meetings</p>
        </div>
        <a href="{{ route('follow-ups.index', ['when' => 'due']) }}" class="card card-body block transition hover:border-brand-500">
            <p class="text-sm text-slate-500">Follow-ups</p>
            <p class="mt-1 text-sm font-medium text-brand-700">See follow-ups due →</p>
        </a>
    </div>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-4 lg:items-end">
        <x-input name="from" type="date" label="From" :value="$filters['from']" />
        <x-input name="to" type="date" label="To" :value="$filters['to']" />
        <x-input name="q" label="Contact" :value="$filters['q'] ?? ''" placeholder="Doctor or firm name" />
        <x-select name="type" label="Contact type" :options="$types" :value="$filters['type'] ?? ''" placeholder="All" />
        <x-select name="outcome" label="Outcome" :options="$outcomes" :value="$filters['outcome'] ?? ''" placeholder="All" />
        <x-select name="result" label="Met?" :options="['met' => 'Met', 'not_met' => 'Not met']" :value="$filters['result'] ?? ''" placeholder="All" />
        <x-select name="territory_id" label="Territory" :options="$territories" :value="$filters['territory_id'] ?? ''" placeholder="All" />
        @if (count($users) > 1)
            <x-select name="user_id" label="Executive" :options="$users" :value="$filters['user_id'] ?? ''" placeholder="All" />
        @endif
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary">Filter</button>
            <a href="{{ route('visits.index') }}" class="btn btn-secondary">Reset</a>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>When</th><th>Contact</th><th>Purpose / outcome</th><th class="text-right">Products</th><th>Follow-up</th><th>Plan</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($visits as $visit)
                    <tr>
                        <td class="whitespace-nowrap">
                            <a href="{{ route('visits.show', $visit) }}" class="font-medium text-brand-700 hover:underline">{{ $visit->visited_at->format('d M, h:i A') }}</a>
                            @if (count($users) > 1)<div class="text-xs text-slate-500">{{ $visit->user->name }}</div>@endif
                        </td>
                        <td>
                            <a href="{{ $visit->contactRoute() }}" class="text-slate-900 hover:underline">{{ $visit->contactName() }}</a>
                            <div class="text-xs text-slate-500">{{ $visit->contactTypeEnum()->label() }}</div>
                        </td>
                        <td>
                            <div>{{ $visit->purpose->label() }}</div>
                            <span @class(['badge mt-0.5', 'bg-emerald-50 text-emerald-700' => $visit->is_successful, 'bg-red-50 text-red-700' => ! $visit->is_successful])>{{ $visit->outcome->label() }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ $visit->products_count }}</td>
                        <td class="whitespace-nowrap">
                            @if ($visit->next_follow_up_date)
                                <span @class(['text-slate-400 line-through' => ! $visit->hasOpenFollowUp()])>{{ $visit->next_follow_up_date->format('d M Y') }}</span>
                            @else — @endif
                        </td>
                        <td class="text-xs">{{ $visit->planItem ? 'Planned' : 'Unplanned' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">No visits in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $visits->links() }}</div>
</x-layouts.app>
