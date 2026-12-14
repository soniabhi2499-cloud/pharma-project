<?php

namespace App\Services\Reports;

use App\Models\Target;
use App\Services\Targets\Achievement;
use App\Support\Money;
use App\Support\Period;
use App\Support\WorkspaceRules;

/** Target vs achievement for the months the period touches. */
class TargetReport extends Report
{
    public function title(): string
    {
        return 'Target vs achievement';
    }

    public function description(): string
    {
        return 'Monthly order, collection, meeting and product targets against what was achieved.';
    }

    public function rules(): array
    {
        return ['user_id' => ['nullable', 'integer', WorkspaceRules::exists('users')]];
    }

    public function filters(): array
    {
        return [['name' => 'user_id', 'label' => 'Executive', 'options' => Options::users(), 'placeholder' => 'Everyone and team']];
    }

    public function build(Period $period, array $filters): array
    {
        $targets = Target::query()
            ->whereDate('month', '>=', $period->from->copy()->startOfMonth())->whereDate('month', '<=', $period->to)
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->with(['user:id,name', 'products.product:id,code,name,pack_size'])
            ->orderBy('month')->get()
            ->sortBy(fn (Target $t) => [$t->month->toDateString(), $t->user_id ? 1 : 0, $t->user?->name])->values();

        $sum = ['ot' => '0.00', 'oa' => '0.00', 'ct' => '0.00', 'ca' => '0.00', 'mt' => 0, 'ma' => 0];
        $onTarget = 0;
        $withOrderTarget = 0;
        $rows = [];
        $productRows = [];
        foreach ($targets as $t) {
            $done = Achievement::of($t, $period->from, $period->to);
            $individual = $t->user_id !== null;

            if ($individual) {
                // Totals add up executives only: a team target overlaps theirs.
                if ($t->order_value !== null) {
                    $sum['ot'] = Money::add($sum['ot'], (string) $t->order_value);
                    $sum['oa'] = Money::add($sum['oa'], $done['order_value']);
                    $withOrderTarget++;
                    $onTarget += bccomp($done['order_value'], (string) $t->order_value, 2) >= 0 ? 1 : 0;
                }
                if ($t->collection_value !== null) {
                    $sum['ct'] = Money::add($sum['ct'], (string) $t->collection_value);
                    $sum['ca'] = Money::add($sum['ca'], $done['collection_value']);
                }
                if ($t->meetings !== null) {
                    $sum['mt'] += $t->meetings;
                    $sum['ma'] += $done['meetings'];
                }
            }

            $rows[] = [
                $t->ownerName(),
                $t->month->format('M Y'),
                $t->order_value, $t->order_value !== null ? $done['order_value'] : null, Achievement::pct($done['order_value'], $t->order_value),
                $t->collection_value, $t->collection_value !== null ? $done['collection_value'] : null, Achievement::pct($done['collection_value'], $t->collection_value),
                $t->meetings, $t->meetings !== null ? $done['meetings'] : null, Achievement::pct($done['meetings'], $t->meetings),
            ];

            foreach ($t->products as $line) {
                $got = $done['products'][$line->product_id] ?? ['qty' => 0, 'value' => '0.00'];
                $productRows[] = [
                    $t->ownerName(), $t->month->format('M Y'),
                    $line->product ? $line->product->name.($line->product->pack_size ? ' '.$line->product->pack_size : '') : '#'.$line->product_id,
                    $line->qty, $line->qty !== null ? $got['qty'] : null, Achievement::pct($got['qty'], $line->qty),
                    $line->value, $line->value !== null ? $got['value'] : null, Achievement::pct($got['value'], $line->value),
                ];
            }
        }

        $partial = $period->to->lt($period->to->copy()->endOfMonth()->startOfDay()) || $period->from->gt($period->from->copy()->startOfMonth());

        return [
            'summary' => [
                ['label' => 'Orders vs target', 'value' => ($p = Achievement::pct($sum['oa'], $sum['ot'])) !== null ? $p.'%' : '—', 'hint' => Money::inr($sum['oa']).' of '.Money::inr($sum['ot'])],
                ['label' => 'Collections vs target', 'value' => ($p = Achievement::pct($sum['ca'], $sum['ct'])) !== null ? $p.'%' : '—', 'hint' => Money::inr($sum['ca']).' of '.Money::inr($sum['ct'])],
                ['label' => 'Meetings vs target', 'value' => ($p = Achievement::pct($sum['ma'], $sum['mt'])) !== null ? $p.'%' : '—', 'hint' => $sum['ma'].' of '.$sum['mt']],
                ['label' => 'Executives on order target', 'value' => $onTarget.' / '.$withOrderTarget],
            ],
            'tables' => [
                [
                    'title' => 'Targets',
                    'note' => 'Orders count by who booked them (net of cancellations), collections by who recorded them (reversals excluded), meetings where the contact was met. '
                        .'Totals and summary add up executives only, since a whole-team target overlaps theirs.'
                        .($partial ? ' The period covers part of a month, so achievement is only up to the period end while the target is for the whole month.' : ''),
                    'columns' => [['For', 'text'], ['Month', 'text'], ['Orders target', 'money'], ['Orders done', 'money'], ['Orders', 'pct'], ['Collections target', 'money'], ['Collected', 'money'], ['Collections', 'pct'], ['Meetings target', 'int'], ['Met', 'int'], ['Meetings', 'pct']],
                    'rows' => $rows,
                    'totals' => ['Executives', '', $sum['ot'], $sum['oa'], Achievement::pct($sum['oa'], $sum['ot']), $sum['ct'], $sum['ca'], Achievement::pct($sum['ca'], $sum['ct']), $sum['mt'], $sum['ma'], Achievement::pct($sum['ma'], $sum['mt'])],
                    'empty' => 'No targets set for these months. Add them under Targets.',
                ],
                [
                    'title' => 'Product targets',
                    'columns' => [['For', 'text'], ['Month', 'text'], ['Product', 'text'], ['Target units', 'int'], ['Units booked', 'int'], ['Units', 'pct'], ['Target value', 'money'], ['Value booked', 'money'], ['Value', 'pct']],
                    'rows' => $productRows,
                    'empty' => 'No product targets for these months.',
                ],
            ],
        ];
    }
}
