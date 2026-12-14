<?php

namespace App\Services\Reports;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Support\Money;
use App\Support\Period;
use App\Support\Permissions;
use App\Support\WorkspaceRules;
use Illuminate\Validation\Rule;

/** Expense claims in the period by executive and category. People without expenses.approve see only their own. */
class ExpenseReport extends Report
{
    public function title(): string
    {
        return 'Expenses';
    }

    public function description(): string
    {
        return 'Claimed, approved, pending and rejected expenses by executive and category, with every claim listed.';
    }

    private function approver(): bool
    {
        return (bool) auth()->user()?->can(Permissions::EXPENSES_APPROVE);
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', WorkspaceRules::exists('users')],
            'category' => ['nullable', Rule::enum(ExpenseCategory::class)],
            'status' => ['nullable', Rule::enum(ExpenseStatus::class)],
        ];
    }

    public function filters(): array
    {
        return array_values(array_filter([
            $this->approver() ? ['name' => 'user_id', 'label' => 'Executive', 'options' => Options::users(), 'placeholder' => 'Everyone'] : null,
            ['name' => 'category', 'label' => 'Category', 'options' => ExpenseCategory::options(), 'placeholder' => 'All categories'],
            ['name' => 'status', 'label' => 'Status', 'options' => ExpenseStatus::options(), 'placeholder' => 'All statuses'],
        ]));
    }

    /** "42.5", "40" — kilometres without trailing zeros. */
    private static function km(string $km): string
    {
        return str_contains($km, '.') ? rtrim(rtrim($km, '0'), '.') : $km;
    }

    public function build(Period $period, array $filters): array
    {
        $userId = $this->approver() ? ($filters['user_id'] ?? null) : auth()->id();

        $expenses = Expense::query()
            ->whereDate('expense_date', '>=', $period->from)->whereDate('expense_date', '<=', $period->to)
            ->when($userId, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->with(['user:id,name', 'reviewer:id,name'])
            ->orderBy('expense_date')->orderBy('id')->get();

        $blank = ['count' => 0, 'claimed' => '0.00', 'approved' => '0.00', 'pending' => '0.00', 'rejected' => '0.00', 'km' => '0.0'];
        $total = $blank;
        $byUser = [];
        $byCategory = [];
        $rows = [];
        foreach ($expenses as $e) {
            $name = $e->user?->name ?? '#'.$e->user_id;
            $byUser[$name] ??= $blank;
            $byCategory[$e->category->value] ??= $blank;
            foreach ([&$total, &$byUser[$name], &$byCategory[$e->category->value]] as &$b) {
                $b['count']++;
                $b['claimed'] = Money::add($b['claimed'], (string) $e->amount);
                $b['km'] = bcadd($b['km'], (string) ($e->km ?? '0'), 1);
                match ($e->status) {
                    ExpenseStatus::Approved => $b['approved'] = Money::add($b['approved'], (string) $e->approved_amount),
                    ExpenseStatus::Pending => $b['pending'] = Money::add($b['pending'], (string) $e->amount),
                    ExpenseStatus::Rejected => $b['rejected'] = Money::add($b['rejected'], (string) $e->amount),
                };
            }
            unset($b);

            $rows[] = [
                self::link($e->expense_date->format('d M Y'), route('expenses.show', $e)),
                $name,
                $e->category->label(),
                $e->description,
                $e->route(),
                $e->km !== null ? self::km((string) $e->km) : null,
                (string) $e->amount,
                $e->approved_amount !== null ? (string) $e->approved_amount : null,
                $e->status->label(),
                $e->bill_path ? 'Yes' : 'No',
                $e->reviewer ? $e->reviewer->name.($e->review_note ? ': '.$e->review_note : '') : '',
            ];
        }
        ksort($byUser);

        $line = fn (string $label, array $b) => [$label, $b['count'], $b['claimed'], $b['approved'], $b['pending'], $b['rejected'], self::km($b['km'])];
        $summaryColumns = [['Claims', 'int'], ['Claimed', 'money'], ['Approved', 'money'], ['Pending', 'money'], ['Rejected', 'money'], ['Km', 'text']];

        return [
            'summary' => [
                ['label' => 'Claimed', 'value' => Money::inr($total['claimed']), 'hint' => $total['count'].' claims'],
                ['label' => 'Approved', 'value' => Money::inr($total['approved']), 'hint' => 'Payable'],
                ['label' => 'Pending approval', 'value' => Money::inr($total['pending']), 'tone' => (float) $total['pending'] > 0 ? 'warn' : null],
                ['label' => 'Rejected', 'value' => Money::inr($total['rejected'])],
                ['label' => 'Travel', 'value' => self::km($total['km']).' km'],
            ],
            'tables' => [
                [
                    'title' => 'By executive',
                    'columns' => array_merge([['Executive', 'text']], $summaryColumns),
                    'rows' => array_map(fn ($name, $b) => $line($name, $b), array_keys($byUser), $byUser),
                    'totals' => $line('Total', $total),
                    'empty' => 'No expenses in this period.',
                ],
                [
                    'title' => 'By category',
                    'columns' => array_merge([['Category', 'text']], $summaryColumns),
                    'rows' => collect(ExpenseCategory::cases())->filter(fn ($c) => isset($byCategory[$c->value]))
                        ->map(fn ($c) => $line($c->label(), $byCategory[$c->value]))->values()->all(),
                    'totals' => $line('Total', $total),
                    'empty' => 'No expenses in this period.',
                ],
                [
                    'title' => 'Expense claims',
                    'note' => 'Approved shows the amount approved, which can be less than claimed.',
                    'columns' => [['Date', 'text'], ['Executive', 'text'], ['Category', 'text'], ['Description', 'text'], ['Route', 'text'], ['Km', 'text'], ['Claimed', 'money'], ['Approved', 'money'], ['Status', 'text'], ['Bill', 'text'], ['Reviewed', 'text']],
                    'rows' => $rows,
                    'totals' => ['Total', '', '', '', '', null, $total['claimed'], $total['approved'], '', '', ''],
                    'empty' => 'No expenses in this period.',
                ],
            ],
        ];
    }
}
