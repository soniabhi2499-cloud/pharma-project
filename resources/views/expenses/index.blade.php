@php
    use App\Enums\ExpenseCategory;
    use App\Http\Controllers\Expenses\ExpenseController;
    use App\Support\Money;
    $me = auth()->id();
    $bulk = $approver && $filters['status'] === 'pending';
@endphp
<x-layouts.app title="Expenses">
    <x-page-header title="Expenses" :subtitle="$approver ? 'Expense claims from the team. Approve in full, approve less with a reason, or reject.' : 'Your expense claims and their approval status.'">
        <a href="{{ route('reports.show', 'expenses') }}" class="btn btn-secondary"><x-icon name="chart" class="h-4 w-4" /> Report</a>
        <a href="{{ route('expenses.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add expense</a>
    </x-page-header>
    <x-error-banner :keys="['expense', 'ids']" />

    <div class="stagger mb-5 grid grid-cols-2 gap-3 sm:gap-4 sm:grid-cols-3">
        <div class="card card-body"><p class="text-sm text-slate-500">Pending approval</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums text-amber-700">{{ Money::inr($totals['pending']) }}</p><p class="text-xs text-slate-500">{{ $totals['pending_count'] }} claims</p></div>
        <div class="card card-body"><p class="text-sm text-slate-500">Approved</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($totals['approved']) }}</p></div>
        <div class="card card-body"><p class="text-sm text-slate-500">Rejected</p><p class="mt-1 text-lg font-extrabold tracking-tight sm:text-2xl tabular-nums">{{ Money::inr($totals['rejected']) }}</p></div>
    </div>

    <nav class="scroll-x mb-4" aria-label="Expense status">
        @foreach (ExpenseController::TABS as $key => $label)
            <a href="{{ route('expenses.index', array_merge(request()->except('page', 'status'), ['status' => $key])) }}"
                @class(['chip', 'chip-active' => $filters['status'] === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <input type="hidden" name="status" value="{{ $filters['status'] }}">
        @if ($approver)
            <x-select name="user_id" label="Executive" :options="$users" :value="$filters['user_id'] ?? ''" placeholder="Everyone" />
        @endif
        <x-select name="category" label="Category" :options="ExpenseCategory::options()" :value="$filters['category'] ?? ''" placeholder="All categories" />
        <x-input name="from" type="date" label="From" :value="$filters['from'] ?? ''" />
        <x-input name="to" type="date" label="To" :value="$filters['to'] ?? ''" />
        <div class="flex gap-2"><button type="submit" class="btn btn-secondary">Filter</button><a href="{{ route('expenses.index') }}" class="btn btn-secondary">Reset</a></div>
    </form>

    <form method="POST" action="{{ route('expenses.approve-many') }}" data-confirm="Approve the ticked expenses in full?">
        @csrf
        <div class="card overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        @if ($bulk)<th class="w-8"></th>@endif
                        <th>Date</th>@if ($approver)<th>Executive</th>@endif<th>Category</th><th>Details</th><th class="text-right">Claimed</th><th class="text-right">Approved</th><th>Status</th><th>Bill</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($expenses as $e)
                        <tr>
                            @if ($bulk)<td>@if ($e->user_id !== $me)<input type="checkbox" name="ids[]" value="{{ $e->id }}" class="rounded border-slate-300" aria-label="Select expense">@endif</td>@endif
                            <td class="whitespace-nowrap"><a href="{{ route('expenses.show', $e) }}" class="font-medium text-brand-700 hover:underline">{{ $e->expense_date->format('d M Y') }}</a></td>
                            @if ($approver)<td>{{ $e->user?->name }}</td>@endif
                            <td class="text-sm">{{ $e->category->label() }}</td>
                            <td class="text-sm">{{ $e->description }}@if ($e->route())<div class="text-xs text-slate-500">{{ $e->route() }}{{ $e->km ? ' · '.rtrim(rtrim($e->km, '0'), '.').' km' : '' }}</div>@endif</td>
                            <td class="text-right tabular-nums">{{ Money::inr($e->amount) }}</td>
                            <td class="text-right tabular-nums">{{ $e->approved_amount !== null ? Money::inr($e->approved_amount) : '—' }}</td>
                            <td><span class="badge {{ $e->status->badgeClasses() }}">{{ $e->status->label() }}</span></td>
                            <td>@if ($e->bill_path)<a href="{{ route('expenses.bill', $e) }}" target="_blank" class="text-sm text-brand-700 hover:underline">View</a>@else<span class="text-xs text-slate-400">—</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-slate-500">No expenses here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($bulk && $expenses->isNotEmpty())
            <button type="submit" class="btn btn-primary mt-3">Approve ticked in full</button>
        @endif
    </form>
    <div class="mt-4">{{ $expenses->links() }}</div>
</x-layouts.app>
