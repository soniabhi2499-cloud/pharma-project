<?php

namespace App\Services\Reports;

use App\Enums\PaymentMode;
use App\Models\Customer;
use App\Models\Receipt;
use App\Support\Money;
use App\Support\Period;
use Illuminate\Validation\Rule;

/** Receipts in the period with mode, reference and the invoices each was applied to. */
class CollectionsReport extends Report
{
    public function title(): string
    {
        return 'Collections';
    }

    public function description(): string
    {
        return 'Receipts by date with mode, reference and invoices applied, with a summary by payment mode.';
    }

    public function rules(): array
    {
        return [
            'mode' => ['nullable', Rule::enum(PaymentMode::class)],
            'customer_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('customers')],
            'territory_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('territories')],
            'user_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('users')],
        ];
    }

    public function filters(): array
    {
        return [
            ['name' => 'mode', 'label' => 'Mode', 'options' => PaymentMode::options(), 'placeholder' => 'All modes'],
            ['name' => 'customer_id', 'label' => 'Customer', 'options' => Options::customers(), 'placeholder' => 'All customers'],
            ['name' => 'territory_id', 'label' => 'Territory', 'options' => Options::territories(), 'placeholder' => 'All territories'],
            ['name' => 'user_id', 'label' => 'Recorded by', 'options' => Options::users(), 'placeholder' => 'Everyone'],
        ];
    }

    public function build(Period $period, array $filters): array
    {
        $receipts = Receipt::query()
            ->whereDate('receipt_date', '>=', $period->from)->whereDate('receipt_date', '<=', $period->to)
            ->when($filters['mode'] ?? null, fn ($q, $m) => $q->where('mode', $m))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['territory_id'] ?? null, fn ($q, $id) => $q->whereIn('customer_id', Customer::where('territory_id', $id)->select('id')))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->with(['customer:id,code,firm_name', 'user:id,name', 'allocations.invoice:id,invoice_number'])
            ->orderBy('receipt_date')->orderBy('id')->get();

        $byMode = [];
        $total = ['count' => 0, 'amount' => '0.00', 'allocated' => '0.00', 'advance' => '0.00'];
        $reversed = ['count' => 0, 'amount' => '0.00'];
        $rows = [];
        foreach ($receipts as $r) {
            $active = $r->isActive();
            if ($active) {
                $m = $r->mode->value;
                $byMode[$m] ??= ['count' => 0, 'amount' => '0.00', 'allocated' => '0.00', 'advance' => '0.00'];
                foreach ([&$byMode[$m], &$total] as &$bucket) {
                    $bucket['count']++;
                    $bucket['amount'] = Money::add($bucket['amount'], (string) $r->amount);
                    $bucket['allocated'] = Money::add($bucket['allocated'], (string) $r->allocated_amount);
                    $bucket['advance'] = Money::add($bucket['advance'], (string) $r->unallocated_amount);
                }
                unset($bucket);
            } else {
                $reversed['count']++;
                $reversed['amount'] = Money::add($reversed['amount'], (string) $r->amount);
            }

            $rows[] = [
                self::link($r->receipt_number, route('receipts.show', $r)),
                $r->receipt_date->format('d M Y'),
                $r->customer?->firm_name,
                $r->mode->shortLabel(),
                trim(($r->reference ?? '').($r->instrument_date ? ' · dt '.$r->instrument_date->format('d M Y') : '').($r->bank ? ' · '.$r->bank : ''), ' ·'),
                $active ? (string) $r->amount : null,
                $active ? (string) $r->allocated_amount : null,
                $active ? (string) $r->unallocated_amount : null,
                $active
                    ? $r->allocations->map(fn ($a) => ($a->invoice?->invoice_number ?? '?').' '.Money::inr($a->amount))->implode(', ')
                    : 'Reversed'.($r->reversal_reason ? ': '.$r->reversal_reason : ''),
                $r->user?->name,
            ];
        }

        $modeRows = [];
        foreach (PaymentMode::cases() as $mode) {
            if ($b = $byMode[$mode->value] ?? null) {
                $modeRows[] = [$mode->label(), $b['count'], $b['amount'], $b['allocated'], $b['advance'], self::pct((float) $b['amount'], (float) $total['amount'])];
            }
        }

        return [
            'summary' => [
                ['label' => 'Collected', 'value' => Money::inr($total['amount']), 'hint' => $total['count'].' receipts'],
                ['label' => 'Applied to invoices', 'value' => Money::inr($total['allocated'])],
                ['label' => 'Left as advance', 'value' => Money::inr($total['advance']), 'hint' => 'Not yet applied'],
                ['label' => 'Reversed (excluded)', 'value' => Money::inr($reversed['amount']), 'hint' => $reversed['count'].' receipts dated in this period', 'tone' => $reversed['count'] ? 'warn' : null],
            ],
            'tables' => [
                [
                    'title' => 'By payment mode',
                    'columns' => [['Mode', 'text'], ['Receipts', 'int'], ['Amount', 'money'], ['Applied', 'money'], ['Advance', 'money'], ['Share', 'pct']],
                    'rows' => $modeRows,
                    'totals' => ['Total', $total['count'], $total['amount'], $total['allocated'], $total['advance'], $total['count'] ? 100.0 : null],
                    'empty' => 'No collections in this period.',
                ],
                [
                    'title' => 'Receipts',
                    'note' => 'Applied amounts are as they stand today. Reversed receipts are listed but not counted.',
                    'columns' => [['Receipt', 'text'], ['Date', 'text'], ['Customer', 'text'], ['Mode', 'text'], ['Reference', 'text'], ['Amount', 'money'], ['Applied', 'money'], ['Advance', 'money'], ['Applied to', 'text'], ['Recorded by', 'text']],
                    'rows' => $rows,
                    'totals' => ['Total', '', '', '', '', $total['amount'], $total['allocated'], $total['advance'], '', ''],
                    'empty' => 'No receipts in this period.',
                ],
            ],
        ];
    }
}
