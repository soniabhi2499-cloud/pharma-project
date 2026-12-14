@php
    use App\Enums\TaskType;
    use App\Http\Controllers\Tasks\TaskController;
    $types = collect(TaskType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all();
@endphp
<x-layouts.app title="Tasks & reminders">
    <x-page-header title="Tasks & reminders" subtitle="Follow-ups raised automatically from visits, orders, dispatches and dues, plus your own reminders.">
        <a href="{{ route('tasks.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add reminder</a>
    </x-page-header>

    <div class="stagger grid-cols-2 mb-4 grid gap-3 sm:gap-4 sm:grid-cols-3">
        <a href="{{ route('tasks.index', array_merge(request()->except('page', 'view'), ['view' => 'due'])) }}" class="card card-body block">
            <p class="text-sm text-slate-500">Due now</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ $counts['due'] }}</p>
        </a>
        <a href="{{ route('tasks.index', array_merge(request()->except('page', 'view'), ['view' => 'due'])) }}" class="card card-body block">
            <p class="text-sm text-slate-500">Overdue (before today)</p><p @class(['mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums', 'text-red-600' => $counts['overdue'] > 0])>{{ $counts['overdue'] }}</p>
        </a>
        <a href="{{ route('tasks.index', array_merge(request()->except('page', 'view'), ['view' => 'upcoming'])) }}" class="card card-body block">
            <p class="text-sm text-slate-500">Upcoming</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ $counts['upcoming'] }}</p>
        </a>
    </div>

    <nav class="scroll-x mb-4" aria-label="Task view">
        @foreach (TaskController::VIEWS as $key => $label)
            <a href="{{ route('tasks.index', array_merge(request()->except('page', 'view'), ['view' => $key])) }}"
                @class(['chip', 'chip-active' => $filters['view'] === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-3 lg:items-end">
        <input type="hidden" name="view" value="{{ $filters['view'] }}">
        <x-select name="type" label="Type" :options="$types" :value="$filters['type'] ?? ''" placeholder="All types" data-autosubmit />
        <x-select name="who" label="Showing" :options="['me' => 'Mine and unassigned', 'all' => 'Whole team']" :value="$filters['who']" data-autosubmit />
        <div class="flex gap-2 sm:items-end"><button type="submit" class="btn btn-secondary">Filter</button><a href="{{ route('tasks.index') }}" class="btn btn-secondary">Reset</a></div>
    </form>

    <div class="space-y-2">
        @forelse ($tasks as $task)
            <div class="card card-body relative flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge {{ $task->type->badgeClasses() }}">{{ $task->type->label() }}</span>
                        <span class="font-medium text-ink-900">{{ $task->title }}</span>
                        @if ($task->status->isPending() && $task->isOverdue())
                            <span class="badge bg-red-50 text-red-700">Overdue {{ $task->remind_on->diffInDays(today()) }}d</span>
                        @endif
                        @if ($task->status === App\Enums\TaskStatus::Snoozed)
                            <span class="badge bg-slate-100 text-slate-600">Snoozed</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-slate-500">
                        Due {{ $task->due_date->format('d M Y') }}
                        @if (! $task->remind_on->eq($task->due_date)) · remind {{ $task->remind_on->format('d M Y') }} @endif
                        · {{ $task->assignee?->name ?? 'Team' }}
                        @if ($url = $task->sourceUrl())
                            · <a href="{{ $url }}" class="text-brand-700 hover:underline">{{ $task->sourceLabel() }}</a>
                        @endif
                    </p>
                    @if ($task->notes)<p class="mt-1 text-sm whitespace-pre-line text-slate-600">{{ $task->notes }}</p>@endif
                    @unless ($task->status->isPending())
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $task->status->label() }} {{ $task->completed_at?->format('d M Y, h:i A') }}
                            {{ $task->completer ? 'by '.$task->completer->name : '(automatically)' }}
                            @if ($task->resolution) — {{ $task->resolution }} @endif
                        </p>
                    @endunless
                </div>

                @if ($task->status->isPending())
                    <div class="flex shrink-0 flex-wrap items-start gap-2 max-sm:[&>*]:flex-1 max-sm:[&_.btn]:w-full">
                        <form method="POST" action="{{ route('tasks.complete', $task) }}">@csrf
                            <button type="submit" class="btn btn-primary"><x-icon name="check" class="h-4 w-4" /> Done</button>
                        </form>
                        <details class="sm:relative">
                            <summary class="btn btn-secondary cursor-pointer list-none">More</summary>
                            <div class="absolute inset-x-3 z-20 mt-2 space-y-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-[var(--shadow-lift)] sm:inset-x-auto sm:right-0 sm:w-72">
                                <form method="POST" action="{{ route('tasks.complete', $task) }}" class="space-y-2">@csrf
                                    <input name="resolution" maxlength="255" class="form-input" placeholder="Outcome note (optional)">
                                    <button type="submit" class="btn btn-secondary w-full">Done with note</button>
                                </form>
                                <form method="POST" action="{{ route('tasks.snooze', $task) }}" class="space-y-2">@csrf
                                    <p class="text-xs font-medium text-slate-500 uppercase">Snooze until</p>
                                    <div class="flex gap-1">
                                        @foreach ([1 => 'Tomorrow', 3 => '+3 days', 7 => '+7 days'] as $days => $label)
                                            <button type="submit" name="until" value="{{ today()->addDays($days)->toDateString() }}" class="btn btn-secondary flex-1 px-2 text-xs">{{ $label }}</button>
                                        @endforeach
                                    </div>
                                </form>
                                <form method="POST" action="{{ route('tasks.snooze', $task) }}" class="flex gap-2">@csrf
                                    <input type="date" name="until" min="{{ today()->addDay()->toDateString() }}" max="{{ today()->addDays(90)->toDateString() }}" required class="form-input">
                                    <button type="submit" class="btn btn-secondary">Snooze</button>
                                </form>
                                <div class="flex gap-2 border-t border-slate-100 pt-3">
                                    @unless ($task->isSystem())
                                        <a href="{{ route('tasks.edit', $task) }}" class="btn btn-secondary flex-1">Edit</a>
                                    @endunless
                                    <form method="POST" action="{{ route('tasks.dismiss', $task) }}" class="flex-1" data-confirm="{{ $task->isSystem() ? 'Dismiss this reminder? It will not come back for the same due date.' : 'Cancel this reminder?' }}">@csrf
                                        <button type="submit" class="btn btn-secondary w-full text-red-700">Dismiss</button>
                                    </form>
                                </div>
                            </div>
                        </details>
                    </div>
                @endif
            </div>
        @empty
            <div class="card card-body py-10 text-center text-slate-500">
                {{ $filters['view'] === 'due' ? 'Nothing due. You are all caught up.' : 'No tasks here.' }}
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $tasks->links() }}</div>
</x-layouts.app>
