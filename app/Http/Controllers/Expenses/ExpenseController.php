<?php

namespace App\Http\Controllers\Expenses;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\User;
use App\Services\Expenses\ExpenseService;
use App\Support\Money;
use App\Support\Permissions;
use App\Support\WorkspaceRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public const TABS = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'];

    public function __construct(private ExpenseService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $approver = $user->can(Permissions::EXPENSES_APPROVE);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(self::TABS))],
            'user_id' => ['nullable', 'integer'],
            'category' => ['nullable', Rule::enum(ExpenseCategory::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $filters['status'] ??= $approver ? 'pending' : 'all';

        $base = Expense::query()
            ->when(! $approver, fn ($q) => $q->where('user_id', $user->id))
            ->when($approver && ($filters['user_id'] ?? null), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '<=', $d));
        $list = (clone $base)->when($filters['status'] !== 'all', fn ($q) => $q->where('status', $filters['status']));

        return view('expenses.index', [
            'expenses' => $list->with('user:id,name')->orderByDesc('expense_date')->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => $filters,
            'approver' => $approver,
            'users' => $approver ? User::where('workspace_id', $user->workspace_id)->orderBy('name')->pluck('name', 'id')->all() : [],
            'totals' => [
                'pending' => (string) (clone $base)->where('status', ExpenseStatus::Pending->value)->sum('amount'),
                'pending_count' => (clone $base)->where('status', ExpenseStatus::Pending->value)->count(),
                'approved' => (string) (clone $base)->where('status', ExpenseStatus::Approved->value)->sum('approved_amount'),
                'rejected' => (string) (clone $base)->where('status', ExpenseStatus::Rejected->value)->sum('amount'),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return view('expenses.form', [
            'expense' => new Expense(['expense_date' => today(), 'category' => ExpenseCategory::Travel]),
            'rate' => $request->user()->workspace->expense_km_rate,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $expense = $this->service->submit($request->user(), $this->validated($request), $request->file('bill'));

        return redirect()->route('expenses.index', ['status' => 'pending'])
            ->with('success', 'Expense of '.Money::inr($expense->amount).' submitted for approval.');
    }

    public function show(Request $request, Expense $expense): View
    {
        $this->authorizeView($request->user(), $expense);

        return view('expenses.show', ['expense' => $expense->load('user:id,name', 'reviewer:id,name')]);
    }

    public function edit(Request $request, Expense $expense): View
    {
        abort_unless($expense->user_id === $request->user()->id && $expense->isPending(), 403, 'Only your own pending expenses can be edited.');

        return view('expenses.form', ['expense' => $expense, 'rate' => $request->user()->workspace->expense_km_rate]);
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $data = $this->validated($request);
        $this->service->update($expense, $request->user(), $data, $request->file('bill'), $request->boolean('remove_bill'), $this->lockVersion($request));

        return redirect()->route('expenses.show', $expense)->with('success', 'Expense updated.');
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        $this->service->withdraw($expense, $request->user(), $this->lockVersion($request));

        return redirect()->route('expenses.index')->with('success', 'Expense withdrawn.');
    }

    public function bill(Request $request, Expense $expense): StreamedResponse
    {
        $this->authorizeView($request->user(), $expense);
        abort_unless($expense->bill_path && Storage::disk(ExpenseService::DISK)->exists($expense->bill_path), 404);

        return Storage::disk(ExpenseService::DISK)->response($expense->bill_path, $expense->bill_name);
    }

    public function approve(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate([
            'approved_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);
        $expense = $this->service->approve($expense, $request->user(), $data['approved_amount'] ?? null, $data['review_note'] ?? null, $this->lockVersion($request));

        return back()->with('success', 'Approved '.Money::inr($expense->approved_amount).'.');
    }

    public function reject(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:255']], ['review_note.required' => 'Give a reason for rejecting.']);
        $this->service->reject($expense, $request->user(), $data['review_note'], $this->lockVersion($request));

        return back()->with('success', 'Expense rejected.');
    }

    public function approveMany(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']], ['ids.required' => 'Tick the expenses to approve.']);
        $result = $this->service->approveMany($data['ids'], $request->user());

        return back()->with('success', "{$result['approved']} expense(s) approved in full.".($result['skipped'] ? " {$result['skipped']} skipped (your own, or already reviewed)." : ''));
    }

    private function lockVersion(Request $request): ?int
    {
        return $request->filled('lock_version') ? $request->integer('lock_version') : null;
    }

    private function authorizeView(User $user, Expense $expense): void
    {
        abort_unless($expense->user_id === $user->id || $user->can(Permissions::EXPENSES_APPROVE), 404);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'expense_date' => ['required', 'date', 'before_or_equal:today', 'after:'.today()->subYear()->toDateString()],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'description' => ['nullable', 'string', 'max:255'],
            'from_place' => ['nullable', 'string', 'max:120'],
            'to_place' => ['nullable', 'string', 'max:120'],
            'km' => ['nullable', 'numeric', 'min:0.1', 'max:5000', 'decimal:0,1'],
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:1000000', 'decimal:0,2'],
            'bill' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'expense_date.before_or_equal' => 'An expense cannot be dated in the future.',
            'expense_date.after' => 'Expenses older than a year cannot be claimed here.',
            'bill.mimes' => 'Attach a photo (JPG, PNG) or a PDF of the bill.',
            'bill.max' => 'The bill must be 5 MB or smaller.',
        ]);
    }
}
