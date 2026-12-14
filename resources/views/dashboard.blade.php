@php
    use App\Services\Targets\Achievement;
    use App\Support\Money;
    $isToday = $period->asOf()->isToday();
    $asOfLabel = $isToday ? 'now' : 'as of '.(isset($receivables) ? $receivables['as_of']->format('d M Y') : '');
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::before($user->name.' ', ' ');
    $heroChip = 'chip border-white/10 bg-white/[0.07] text-white hover:border-brand-300 hover:bg-white/[0.12] hover:text-white';
@endphp
<x-layouts.app title="Dashboard">
    {{-- Hero --}}
    <section class="relative mb-6 overflow-hidden rounded-[1.5rem] bg-ink-950 p-5 text-white shadow-[var(--shadow-lift)] sm:p-7">
        <div aria-hidden="true" class="bg-grid-light absolute inset-0 opacity-50 [mask-image:linear-gradient(to_left,black,transparent_75%)]"></div>
        <div aria-hidden="true" class="absolute -top-24 -right-16 h-72 w-72 rounded-full bg-brand-500/30 blur-3xl"></div>
        <div aria-hidden="true" class="absolute -bottom-28 left-1/3 h-64 w-64 rounded-full bg-accent-500/20 blur-3xl"></div>
        <svg aria-hidden="true" viewBox="0 0 400 120" fill="none" class="absolute right-0 bottom-0 hidden h-32 w-[26rem] opacity-60 md:block">
            <path d="M10 110 C 80 110, 90 60, 160 60 S 250 20, 300 30 S 370 10, 395 6" stroke="url(#heroRoute)" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="6 10" class="animate-dash" />
            <defs><linearGradient id="heroRoute" x1="0" x2="1"><stop stop-color="#34c8ad" stop-opacity="0" /><stop offset="0.4" stop-color="#34c8ad" /><stop offset="1" stop-color="#38bdf8" /></linearGradient></defs>
            <circle cx="160" cy="60" r="5" fill="#34c8ad" /><circle cx="300" cy="30" r="5" fill="#38bdf8" />
        </svg>

        <div class="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-sm font-medium text-brand-300">{{ now()->format('l, d F Y') }}</p>
                <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $greeting }}, {{ $firstName }}</h1>
                <p class="mt-2 max-w-xl text-sm text-slate-300">
                    @isset($tasks)
                        @if ($tasks['due'])
                            You have <span class="font-semibold text-white">{{ $tasks['due'] }} {{ \Illuminate\Support\Str::plural('task', $tasks['due']) }}</span> due
                        @else
                            No tasks due — you're all caught up
                        @endif
                    @else
                        Here's how {{ $workspace->name }} is doing
                    @endisset
                    @isset($field)
                        @if ($field['planned']) · <span class="font-semibold text-white">{{ $field['completed'] }}/{{ $field['planned'] }}</span> planned calls done today @endif
                    @endisset
                </p>
            </div>
            <div class="scroll-x lg:justify-end">
                @can('visits.manage')<a href="{{ route('visits.create') }}" class="{{ $heroChip }}"><x-icon name="list" class="h-4 w-4 text-brand-300" /> Log visit</a>@endcan
                @can('orders.manage')<a href="{{ route('orders.create') }}" class="{{ $heroChip }}"><x-icon name="cart" class="h-4 w-4 text-brand-300" /> Book order</a>@endcan
                @can('expenses.manage')<a href="{{ route('expenses.create') }}" class="{{ $heroChip }}"><x-icon name="wallet" class="h-4 w-4 text-brand-300" /> Add expense</a>@endcan
                @can('reports.view')<a href="{{ route('reports.index', $period->params()) }}" class="{{ $heroChip }}"><x-icon name="chart" class="h-4 w-4 text-brand-300" /> Reports</a>@endcan
            </div>
        </div>
    </section>

    {{-- Due today --}}
    @isset($tasks)
        <section class="card mb-6 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3.5 sm:px-5">
                <h2 class="flex items-center gap-2 font-bold text-ink-900">
                    <span class="icon-chip h-8 w-8 bg-violet-50 text-violet-600"><x-icon name="tasks" class="h-4 w-4" /></span>
                    Due today
                    <span @class(['badge', 'bg-rose-50 text-rose-700' => $tasks['due'] > 0, 'bg-emerald-50 text-emerald-700' => $tasks['due'] === 0])>{{ $tasks['due'] }}</span>
                    @if ($tasks['overdue'])<span class="hidden text-xs font-medium text-rose-600 sm:inline">{{ $tasks['overdue'] }} carried over from earlier days</span>@endif
                </h2>
                <div class="flex gap-2">
                    <a href="{{ route('tasks.create') }}" class="btn btn-secondary btn-sm"><x-icon name="plus" class="h-3.5 w-3.5" /> Reminder</a>
                    <a href="{{ route('tasks.index') }}" class="btn btn-secondary btn-sm">All tasks →</a>
                </div>
            </div>
            @if ($tasks['list']->isEmpty())
                <div class="flex items-center gap-3 px-5 py-6 text-sm text-slate-500">
                    <span class="icon-chip bg-emerald-50 text-emerald-600"><x-icon name="check-circle" class="h-5 w-5" /></span>
                    Nothing due. You are all caught up.
                </div>
            @else
                <ul class="stagger divide-y divide-slate-100">
                    @foreach ($tasks['list'] as $task)
                        <li class="flex items-center justify-between gap-3 px-4 py-3 transition hover:bg-slate-50/70 sm:px-5">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="badge {{ $task->type->badgeClasses() }}">{{ $task->type->label() }}</span>
                                    @if ($task->isOverdue())<span class="text-xs font-semibold text-rose-600">since {{ $task->remind_on->format('d M') }}</span>@endif
                                </div>
                                <p class="mt-1 truncate text-sm font-semibold text-ink-800">{{ $task->title }}</p>
                                @if ($url = $task->sourceUrl())<a href="{{ $url }}" class="text-xs font-medium text-brand-700 hover:underline">{{ $task->sourceLabel() }}</a>@endif
                            </div>
                            <form method="POST" action="{{ route('tasks.complete', $task) }}" class="shrink-0">@csrf
                                <button type="submit" class="btn btn-secondary btn-sm hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700"><x-icon name="check" class="h-4 w-4" /> Done</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endisset

    {{-- Targets and expenses --}}
    @php
        $t = $target['target'] ?? null;
        $d = $target['done'] ?? null;
        $targetCards = $t ? array_filter([
            ['Orders', $t->order_value, $d['order_value'], true, 'cart'],
            ['Collections', $t->collection_value, $d['collection_value'], true, 'cash'],
            ['Meetings', $t->meetings, $d['meetings'], false, 'users'],
        ], fn ($c) => $c[1] !== null) : [];
        $showExpense = isset($expenses) && ($expenses['approver'] || (float) $expenses['mine_pending'] > 0);
    @endphp
    @if ($targetCards || $showExpense)
        <div class="stagger mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($targetCards as [$label, $goal, $got, $isMoney, $icon])
                @php($pct = Achievement::pct($got, $goal))
                <x-stat :href="route('reports.show', ['report' => 'targets', 'period' => 'month'] + ($t->user_id ? ['user_id' => $t->user_id] : []))"
                    :label="$label.' target · '.($t->user_id ? 'mine' : 'team').', '.$t->month->format('M')"
                    :value="$pct !== null ? $pct.'%' : '—'" :icon="$icon" tone="violet" :progress="$pct"
                    :hint="($isMoney ? Money::inr($got) : $got).' of '.($isMoney ? Money::inr($goal) : $goal)" />
            @endforeach
            @if ($showExpense)
                @if ($expenses['approver'])
                    <x-stat :href="route('expenses.index', ['status' => 'pending'])" label="Expenses to approve" :value="$expenses['to_review']" icon="wallet"
                        :tone="$expenses['to_review'] ? 'amber' : 'slate'" :hint="Money::inr($expenses['to_review_amount']).' claimed'" />
                @else
                    <x-stat :href="route('expenses.index', ['status' => 'pending'])" label="My expenses awaiting approval" :value="Money::inr($expenses['mine_pending'])" icon="wallet" tone="amber" />
                @endif
            @endif
        </div>
    @endif

    <x-period-filter :period="$period" :action="route('dashboard')" />

    @isset($field)
        <h2 class="mb-3 text-xs font-bold tracking-[0.14em] text-slate-400 uppercase">Field work</h2>
        <div class="stagger mb-7 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <x-stat :href="route('beat-plans.today')" label="Today's plan" :value="$field['completed'].' / '.$field['planned']" icon="calendar" tone="sky"
                :progress="$field['planned'] ? round($field['completed'] * 100 / $field['planned']) : null"
                :hint="$field['pending'].' pending · '.$field['visits_today'].' visits logged today'" />
            <x-stat :href="route('visits.index', $period->query(['result' => 'met']))" label="Meetings" :value="$field['meetings']['meetings']" icon="users" tone="brand"
                :hint="collect($field['meetings']['by_type'])->map(fn ($n, $type) => $n.' '.strtolower($type))->implode(' · ')" />
            <x-stat :href="route('visits.index', $period->query(['result' => 'met']))" label="Unique contacts met" :value="$field['meetings']['unique_contacts']" icon="doctor" tone="emerald"
                :hint="collect($field['meetings']['unique_by_type'])->map(fn ($n, $type) => $n.' '.strtolower($type))->implode(' · ').($field['meetings']['attempts'] ? ' · '.$field['meetings']['attempts'].' not met' : '')" />
            <x-stat :href="route('follow-ups.index', ['when' => 'due'])" label="Visit follow-ups due" :value="$field['follow_ups_due']" icon="bell"
                :tone="$field['follow_ups_due'] ? 'rose' : 'slate'" :value-class="$field['follow_ups_due'] ? 'text-rose-600' : 'text-ink-900'" hint="Today or overdue" />
        </div>
    @endisset

    @if (isset($orders) || isset($fulfilment))
        <h2 class="mb-3 text-xs font-bold tracking-[0.14em] text-slate-400 uppercase">Sales</h2>
        <div class="stagger mb-7 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @isset($orders)
                <x-stat :href="route('orders.index', $period->query())" label="Orders booked" :value="Money::inr($orders['net'])" icon="cart" tone="brand"
                    :hint="$orders['count'].' orders, net of '.Money::inr($orders['cancelled']).' cancelled'" />
            @endisset
            @isset($fulfilment)
                <x-stat :href="route('dispatches.index', $period->query())" label="Dispatched" :value="Money::inr($fulfilment['dispatched'])" icon="truck" tone="sky"
                    :hint="$fulfilment['dispatch_count'].' dispatches, reversed excluded'" />
                <x-stat :href="route('reports.show', 'order-dispatch')" label="Pending dispatch (now)" :value="Money::inr($fulfilment['pending_value'])" icon="clock" tone="amber"
                    :hint="isset($orders) ? $orders['open'].' open orders' : null">
                    @if ($fulfilment['in_transit_overdue'])<p class="relative mt-1 text-xs font-semibold text-rose-600">{{ $fulfilment['in_transit_overdue'] }} deliveries overdue</p>@endif
                </x-stat>
            @endisset
            @if (($orders['drafts'] ?? 0) > 0)
                <x-stat :href="route('orders.index', ['status' => 'draft'])" label="Your draft orders" :value="$orders['drafts']" icon="document" tone="amber" value-class="text-amber-600" hint="Not booked until confirmed" />
            @endif
        </div>
    @endif

    @isset($receivables)
        <h2 class="mb-3 text-xs font-bold tracking-[0.14em] text-slate-400 uppercase">Receivables</h2>
        <div class="stagger mb-7 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <x-stat :href="route('receipts.index', $period->query(['status' => 'active']))" label="Collected" :value="Money::inr($receivables['collected'])" icon="cash" tone="emerald"
                :hint="$receivables['receipts'].' receipts, reversed excluded'" />
            <x-stat :href="route('ageing.index', ['as_of' => $receivables['as_of']->toDateString()])" :label="'Outstanding ('.$asOfLabel.')'" :value="Money::inr($receivables['outstanding'])" icon="document" tone="sky"
                :hint="'Advances '.Money::inr($receivables['advances']).' not yet applied'" />
            <x-stat :href="route('ageing.index', ['as_of' => $receivables['as_of']->toDateString()])" :label="'Overdue ('.$asOfLabel.')'" :value="Money::inr($receivables['overdue'])" icon="alert"
                :tone="(float) $receivables['overdue'] > 0 ? 'rose' : 'slate'" :value-class="(float) $receivables['overdue'] > 0 ? 'text-rose-600' : 'text-ink-900'"
                :hint="Money::inr($receivables['over_90']).' over 90 days'" />
            @can('payments.manage')
                <a href="{{ route('receipts.create') }}" class="card group flex flex-col items-start justify-center gap-2 border-dashed border-brand-200 bg-brand-50/40 p-5">
                    <span class="icon-chip bg-linear-to-br from-brand-400 to-brand-600 text-white shadow-[var(--shadow-glow)] transition group-hover:scale-110"><x-icon name="plus" class="h-5 w-5" /></span>
                    <span class="font-bold text-brand-800">Record a receipt</span>
                    <span class="text-xs text-slate-500">Cash, UPI, bank transfer or cheque</span>
                </a>
            @endcan
        </div>
    @endisset

    @isset($masters)
        <h2 class="mb-3 text-xs font-bold tracking-[0.14em] text-slate-400 uppercase">Masters</h2>
        <div class="stagger grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($masters as $m)
                <x-stat :href="route($m['route'], $m['query'] ?? [])" :label="'Active '.strtolower($m['label'])" :value="number_format($m['count'])"
                    :icon="['Doctors' => 'doctor', 'Stockists' => 'building', 'Chemists' => 'building', 'Products' => 'cube'][$m['label']] ?? 'list'" tone="slate" />
            @endforeach
        </div>

        @can('masters.import')
            @if (collect($masters)->sum('count') === 0)
                <div class="card mt-6 flex flex-col items-start gap-4 border-dashed p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-3">
                        <span class="icon-chip bg-brand-50 text-brand-600"><x-icon name="upload" class="h-5 w-5" /></span>
                        <div>
                            <h2 class="font-bold text-ink-900">Get started</h2>
                            <p class="mt-0.5 text-sm text-slate-500">Import your products, stockists and doctors from Excel, or add them one by one.</p>
                        </div>
                    </div>
                    <a href="{{ route('import.index') }}" class="btn btn-primary"><x-icon name="upload" class="h-4 w-4" /> Import from Excel</a>
                </div>
            @endif
        @endcan
    @endisset
</x-layouts.app>
