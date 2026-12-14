<?php

namespace App\Services\Reports;

use App\Enums\ContactType;
use App\Enums\PlanItemStatus;
use App\Enums\VisitOutcome;
use App\Models\BeatPlanItem;
use App\Models\Visit;
use App\Support\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Daily call report: planned vs actual calls, meetings by contact type, outcomes and products detailed. */
class DcrReport extends Report
{
    public function title(): string
    {
        return 'Daily call report (DCR)';
    }

    public function description(): string
    {
        return 'Planned vs actual calls, meetings by contact type, outcomes and products discussed, day by day.';
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('users')],
            'type' => ['nullable', Rule::enum(ContactType::class)],
        ];
    }

    public function filters(): array
    {
        return [
            ['name' => 'user_id', 'label' => 'Executive', 'options' => Options::users(), 'placeholder' => 'Everyone'],
            ['name' => 'type', 'label' => 'Contact type', 'options' => ContactType::options(), 'placeholder' => 'All contacts'],
        ];
    }

    public function build(Period $period, array $filters): array
    {
        $visits = Visit::query()
            ->whereBetween('visited_at', $period->between())
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('contact_type', $t));

        $planItems = BeatPlanItem::query()
            ->join('beat_plans', 'beat_plans.id', '=', 'beat_plan_items.beat_plan_id')
            ->whereDate('beat_plans.plan_date', '>=', $period->from)->whereDate('beat_plans.plan_date', '<=', $period->to)
            // A rescheduled call moves to its new day, so it is not counted on the day it left.
            ->where('beat_plan_items.status', '!=', PlanItemStatus::Rescheduled->value)
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('beat_plans.user_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('beat_plan_items.contact_type', $t));

        $meetings = MeetingSummary::of(clone $visits);
        $plannedVisitIds = BeatPlanItem::query()->whereNotNull('visit_id')->select('visit_id');

        // Day by day.
        $days = [];
        $blank = ['planned' => 0, 'completed' => 0, 'missed' => 0, 'meetings' => 0, 'doctor' => 0, 'stockist' => 0, 'chemist' => 0, 'not_met' => 0, 'unplanned' => 0];
        foreach ((clone $planItems)->toBase()
            ->selectRaw('DATE(beat_plans.plan_date) as day, beat_plan_items.status, COUNT(*) as n')
            ->groupBy('day', 'beat_plan_items.status')->get() as $row) {
            $days[$row->day] ??= $blank;
            $days[$row->day]['planned'] += $row->n;
            if ($row->status === PlanItemStatus::Completed->value) {
                $days[$row->day]['completed'] += $row->n;
            } elseif ($row->status === PlanItemStatus::Missed->value) {
                $days[$row->day]['missed'] += $row->n;
            }
        }
        foreach ((clone $visits)->toBase()
            ->selectRaw('DATE(visited_at) as day, contact_type, is_successful, COUNT(*) as n')
            ->groupBy('day', 'contact_type', 'is_successful')->get() as $row) {
            $days[$row->day] ??= $blank;
            if ($row->is_successful) {
                $days[$row->day]['meetings'] += $row->n;
                $days[$row->day][$row->contact_type] += $row->n;
            } else {
                $days[$row->day]['not_met'] += $row->n;
            }
        }
        foreach ((clone $visits)->toBase()->whereNotIn('id', $plannedVisitIds)
            ->selectRaw('DATE(visited_at) as day, COUNT(*) as n')->groupBy('day')->get() as $row) {
            $days[$row->day] ??= $blank;
            $days[$row->day]['unplanned'] += $row->n;
        }
        ksort($days);

        $total = $blank;
        $dailyRows = [];
        foreach ($days as $day => $d) {
            foreach ($d as $k => $v) {
                $total[$k] += $v;
            }
            $dailyRows[] = [Carbon::parse($day), $d['planned'], $d['completed'], $d['missed'], $d['meetings'], $d['doctor'], $d['stockist'], $d['chemist'], $d['not_met'], $d['unplanned']];
        }

        // Outcomes.
        $visitCount = (clone $visits)->count();
        $outcomes = (clone $visits)->toBase()->select('outcome', DB::raw('COUNT(*) as n'))->groupBy('outcome')->pluck('n', 'outcome');
        $outcomeRows = [];
        foreach (VisitOutcome::cases() as $outcome) {
            if ($n = (int) ($outcomes[$outcome->value] ?? 0)) {
                $outcomeRows[] = [$outcome->label(), $n, self::pct($n, $visitCount)];
            }
        }

        // Products discussed.
        $products = DB::table('visit_products')
            ->join('products', 'products.id', '=', 'visit_products.product_id')
            ->whereIn('visit_products.visit_id', (clone $visits)->select('visits.id'))
            ->leftJoin('visits', 'visits.id', '=', 'visit_products.visit_id')
            ->groupBy('products.id', 'products.code', 'products.name')
            ->orderByDesc(DB::raw('COUNT(*)'))->orderBy('products.name')
            ->get([
                'products.code', 'products.name', DB::raw('COUNT(*) as times'),
                DB::raw('COUNT(DISTINCT visits.doctor_id) as doctors'),
                DB::raw('SUM(visit_products.samples_qty) as samples'),
                DB::raw("SUM(CASE WHEN visit_products.interest = 'high' THEN 1 ELSE 0 END) as high_interest"),
            ]);

        // Visit list.
        $visitRows = (clone $visits)->with(['user:id,name', 'doctor:id,name', 'customer:id,firm_name', 'products:id,name'])
            ->orderBy('visited_at')->get()
            ->map(fn (Visit $v) => [
                self::link($v->visited_at->format('d M Y, h:i A'), route('visits.show', $v)),
                $v->user?->name,
                $v->contactName(),
                $v->contactTypeEnum()->label(),
                $v->purpose->label(),
                $v->outcome->label(),
                $v->products->pluck('name')->implode(', '),
                $v->next_follow_up_date?->format('d M Y') ?? '',
            ])->all();

        $planned = $total['planned'];

        return [
            'summary' => [
                ['label' => 'Meetings', 'value' => $meetings['meetings'], 'hint' => collect($meetings['by_type'])->map(fn ($n, $t) => $n.' '.strtolower($t))->implode(' · ')],
                ['label' => 'Unique contacts met', 'value' => $meetings['unique_contacts'], 'hint' => $meetings['attempts'].' visits where the contact was not met'],
                ['label' => 'Planned calls', 'value' => $planned, 'hint' => $total['completed'].' done · '.$total['missed'].' missed'],
                ['label' => 'Plan achieved', 'value' => $planned ? self::pct($total['completed'], $planned).'%' : '—', 'hint' => $total['unplanned'].' unplanned visits'],
                ['label' => 'Products detailed', 'value' => (int) $products->sum('times'), 'hint' => (int) $products->sum('samples').' samples given'],
            ],
            'tables' => [
                [
                    'title' => 'Day by day',
                    'columns' => [['Date', 'date'], ['Planned', 'int'], ['Plan done', 'int'], ['Missed', 'int'], ['Meetings', 'int'], ['Doctors', 'int'], ['Stockists', 'int'], ['Chemists', 'int'], ['Not met', 'int'], ['Unplanned', 'int']],
                    'rows' => $dailyRows,
                    'totals' => ['Total', $total['planned'], $total['completed'], $total['missed'], $total['meetings'], $total['doctor'], $total['stockist'], $total['chemist'], $total['not_met'], $total['unplanned']],
                    'empty' => 'No plans or visits in this period.',
                ],
                [
                    'title' => 'Outcomes',
                    'columns' => [['Outcome', 'text'], ['Visits', 'int'], ['Share', 'pct']],
                    'rows' => $outcomeRows,
                    'totals' => ['Total', $visitCount, $visitCount ? 100.0 : null],
                ],
                [
                    'title' => 'Products discussed',
                    'columns' => [['Code', 'text'], ['Product', 'text'], ['Times detailed', 'int'], ['Doctors', 'int'], ['Samples', 'int'], ['High interest', 'int']],
                    'rows' => $products->map(fn ($p) => [$p->code, $p->name, (int) $p->times, (int) $p->doctors, (int) $p->samples, (int) $p->high_interest])->all(),
                    'totals' => ['', 'Total', (int) $products->sum('times'), null, (int) $products->sum('samples'), (int) $products->sum('high_interest')],
                ],
                [
                    'title' => 'Visits',
                    'columns' => [['Visited', 'text'], ['Executive', 'text'], ['Contact', 'text'], ['Type', 'text'], ['Purpose', 'text'], ['Outcome', 'text'], ['Products', 'text'], ['Next follow-up', 'text']],
                    'rows' => $visitRows,
                ],
            ],
        ];
    }
}
