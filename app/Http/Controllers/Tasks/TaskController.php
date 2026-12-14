<?php

namespace App\Http\Controllers\Tasks;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\FollowUpEngine;
use App\Support\Contacts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TaskController extends Controller
{
    public const VIEWS = ['due' => 'Due now', 'upcoming' => 'Upcoming', 'completed' => 'Done', 'all' => 'All'];

    public function index(Request $request, FollowUpEngine $engine): View
    {
        $engine->run();

        $filters = $request->validate([
            'view' => ['nullable', Rule::in(array_keys(self::VIEWS))],
            'type' => ['nullable', Rule::enum(TaskType::class)],
            'who' => ['nullable', Rule::in(['me', 'all'])],
        ]);
        $filters['view'] ??= 'due';
        $filters['who'] ??= 'me';
        $user = $request->user();

        $base = Task::query()
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['who'] === 'me', fn ($q) => $q->for($user));

        $list = match ($filters['view']) {
            'due' => (clone $base)->due()->orderBy('remind_on')->orderBy('id'),
            'upcoming' => (clone $base)->pending()->whereDate('remind_on', '>', today())->orderBy('remind_on')->orderBy('id'),
            'completed' => (clone $base)->whereIn('status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value])->orderByDesc('completed_at')->orderByDesc('id'),
            default => (clone $base)->orderByDesc('remind_on')->orderByDesc('id'),
        };

        return view('tasks.index', [
            'tasks' => $list->with(['assignee:id,name', 'completer:id,name', 'source'])
                ->paginate(50)->withQueryString(),
            'filters' => $filters,
            'counts' => [
                'due' => (clone $base)->due()->count(),
                'overdue' => (clone $base)->pending()->whereDate('remind_on', '<', today())->count(),
                'upcoming' => (clone $base)->pending()->whereDate('remind_on', '>', today())->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $contact = Contacts::find($request->query('contact'));

        return view('tasks.form', [
            'task' => new Task(['due_date' => today()->addDay(), 'assigned_to' => $request->user()->id]),
            'contactKey' => $contact ? Contacts::key($contact) : null,
            'contacts' => Contacts::options($contact ? [Contacts::key($contact)] : []),
            'users' => $this->users(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $task = new Task($data);
        $task->type = TaskType::Custom;
        $task->remind_on = $data['due_date'];
        $task->created_by = $request->user()->id;
        $task->save();

        return redirect()->route('tasks.index', ['view' => $task->remind_on->lte(today()) ? 'due' : 'upcoming'])
            ->with('success', 'Reminder added for '.$task->due_date->format('d M Y').'.');
    }

    public function edit(Task $task): View
    {
        abort_if($task->isSystem() || ! $task->status->isPending(), 403, 'Only open custom reminders can be edited.');
        $key = $task->source instanceof Doctor || $task->source instanceof Customer ? Contacts::key($task->source) : null;

        return view('tasks.form', [
            'task' => $task,
            'contactKey' => $key,
            'contacts' => Contacts::options($key ? [$key] : []),
            'users' => $this->users(),
        ]);
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        abort_if($task->isSystem() || ! $task->status->isPending(), 403, 'Only open custom reminders can be edited.');
        $data = $this->validated($request);
        $task->fill($data);
        $task->remind_on = $data['due_date'];
        $task->status = TaskStatus::Open;
        $task->save();

        return redirect()->route('tasks.index')->with('success', 'Reminder updated.');
    }

    public function complete(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['nullable', 'string', 'max:255']]);
        $this->close($task, TaskStatus::Completed, $data['resolution'] ?? null, $request->user());

        return back()->with('success', 'Marked done.');
    }

    public function dismiss(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['nullable', 'string', 'max:255']]);
        $this->close($task, TaskStatus::Cancelled, $data['resolution'] ?? 'Dismissed', $request->user());

        return back()->with('success', $task->isSystem()
            ? 'Dismissed. This reminder will not be raised again for the same due date.'
            : 'Reminder cancelled.');
    }

    public function snooze(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate([
            'until' => ['required', 'date', 'after:today', 'before_or_equal:'.today()->addDays(90)->toDateString()],
        ], ['until.after' => 'Snooze to a later day.', 'until.before_or_equal' => 'Snooze for at most 90 days.']);
        abort_unless($task->status->isPending(), 422, 'This task is already closed.');

        $task->status = TaskStatus::Snoozed;
        $task->remind_on = $data['until'];
        $task->save();

        return back()->with('success', 'Snoozed until '.$task->remind_on->format('d M Y').'.');
    }

    private function close(Task $task, TaskStatus $status, ?string $resolution, User $user): void
    {
        abort_unless($task->status->isPending(), 422, 'This task is already closed.');

        $task->status = $status;
        $task->completed_at = now();
        $task->completed_by = $user->id;
        $task->resolution = $resolution;
        $task->save();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['required', 'date', 'after_or_equal:today'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('workspace_id', $request->user()->workspace_id)->where('is_active', true)],
            'contact' => ['nullable', 'string', 'max:30'],
        ], ['due_date.after_or_equal' => 'The reminder date cannot be in the past.']);

        $contact = null;
        if (! empty($data['contact'])) {
            $contact = Contacts::find($data['contact']);
            if (! $contact) {
                throw \Illuminate\Validation\ValidationException::withMessages(['contact' => 'Choose a doctor or customer from the list.']);
            }
        }
        unset($data['contact']);

        return $data + ['source_type' => $contact?->getMorphClass(), 'source_id' => $contact?->id];
    }

    /** @return array<int, string> */
    private function users(): array
    {
        return User::where('workspace_id', auth()->user()->workspace_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
