<?php

namespace App\Services\Reports;

use App\Enums\DoctorCategory;
use App\Models\Doctor;
use App\Models\Visit;
use App\Support\Period;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Doctor coverage: meetings against each doctor's planned visits per month. */
class CoverageReport extends Report
{
    public function title(): string
    {
        return 'Doctor coverage';
    }

    public function description(): string
    {
        return 'Meetings against each doctor’s visit frequency target, with last and next visit.';
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('users')],
            'territory_id' => ['nullable', 'integer', \App\Support\WorkspaceRules::exists('territories')],
            'category' => ['nullable', Rule::enum(DoctorCategory::class)],
            'show' => ['nullable', 'in:all,short,not_met'],
        ];
    }

    public function filters(): array
    {
        return [
            ['name' => 'user_id', 'label' => 'Meetings by', 'options' => Options::users(), 'placeholder' => 'Everyone'],
            ['name' => 'territory_id', 'label' => 'Territory', 'options' => Options::territories(), 'placeholder' => 'All territories'],
            ['name' => 'category', 'label' => 'Category', 'options' => DoctorCategory::options(), 'placeholder' => 'All categories'],
            ['name' => 'show', 'label' => 'Show', 'options' => ['short' => 'Below target only', 'not_met' => 'Not met at all'], 'placeholder' => 'All doctors'],
        ];
    }

    /** Calendar months the period touches; a part month counts as a whole month of target. */
    public static function months(Period $period): int
    {
        return ($period->to->year * 12 + $period->to->month) - ($period->from->year * 12 + $period->from->month) + 1;
    }

    public function build(Period $period, array $filters): array
    {
        $months = self::months($period);

        $met = Visit::query()->whereBetween('visited_at', $period->between())->whereNotNull('doctor_id')
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->toBase()
            ->select('doctor_id', DB::raw('SUM(CASE WHEN is_successful THEN 1 ELSE 0 END) as meetings'),
                DB::raw('SUM(CASE WHEN is_successful THEN 0 ELSE 1 END) as attempts'),
                DB::raw('MAX(CASE WHEN is_successful THEN visited_at END) as last_met'))
            ->groupBy('doctor_id')->get()->keyBy('doctor_id');

        $doctors = Doctor::active()
            ->when($filters['territory_id'] ?? null, fn ($q, $id) => $q->where('territory_id', $id))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->with('territory:id,name')->orderBy('name')
            ->get(['id', 'code', 'name', 'speciality', 'category', 'territory_id', 'visit_frequency', 'last_visit_at', 'next_visit_date']);

        $rows = [];
        $sum = ['target' => 0, 'credited' => 0, 'with_target' => 0, 'full' => 0, 'part' => 0, 'none' => 0];
        foreach ($doctors as $doctor) {
            $stats = $met->get($doctor->id);
            $meetings = (int) ($stats->meetings ?? 0);
            $target = $doctor->visit_frequency ? $doctor->visit_frequency * $months : null;
            $coverage = $target ? self::pct(min($meetings, $target), $target) : null;

            if ($target) {
                $sum['with_target']++;
                $sum['target'] += $target;
                $sum['credited'] += min($meetings, $target);
                $meetings >= $target ? $sum['full']++ : ($meetings > 0 ? $sum['part']++ : $sum['none']++);
            }

            $show = $filters['show'] ?? 'all';
            if (($show === 'short' && (! $target || $meetings >= $target)) || ($show === 'not_met' && $meetings > 0)) {
                continue;
            }

            $rows[] = [
                'sort' => $coverage ?? 1000,
                'row' => [
                    self::link($doctor->name, route('doctors.show', $doctor)),
                    $doctor->speciality,
                    $doctor->category?->value,
                    $doctor->territory?->name,
                    $target,
                    $meetings,
                    $coverage,
                    (int) ($stats->attempts ?? 0),
                    $stats?->last_met ? \Illuminate\Support\Carbon::parse($stats->last_met)->format('d M Y') : '',
                    $doctor->last_visit_at?->format('d M Y') ?? 'Never',
                    $doctor->next_visit_date?->format('d M Y') ?? '',
                ],
            ];
        }
        usort($rows, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        // Totals of the rows shown, so the table adds up even when filtered to doctors below target.
        $shownTarget = array_sum(array_map(fn ($r) => (int) $r['row'][4], $rows));
        $shownMet = array_sum(array_map(fn ($r) => $r['row'][5], $rows));
        $shownCredited = array_sum(array_map(fn ($r) => $r['row'][4] ? min($r['row'][5], $r['row'][4]) : 0, $rows));

        return [
            'summary' => [
                ['label' => 'Coverage', 'value' => $sum['target'] ? self::pct($sum['credited'], $sum['target']).'%' : '—', 'hint' => $sum['credited'].' of '.$sum['target'].' planned meetings'],
                ['label' => 'Doctors on target', 'value' => $sum['full'], 'hint' => 'of '.$sum['with_target'].' with a visit frequency'],
                ['label' => 'Below target', 'value' => $sum['part'], 'hint' => 'Met, but fewer times than planned'],
                ['label' => 'Not met', 'value' => $sum['none'], 'hint' => 'Doctors with a target and no meeting', 'tone' => $sum['none'] ? 'bad' : null],
            ],
            'tables' => [[
                'title' => 'Doctors',
                'note' => 'Target = visits per month × '.$months.' calendar month'.($months > 1 ? 's' : '').' in the period. Coverage counts meetings up to the target. Doctors without a visit frequency show no target.',
                'columns' => [['Doctor', 'text'], ['Speciality', 'text'], ['Cat.', 'text'], ['Territory', 'text'], ['Target', 'int'], ['Met', 'int'], ['Coverage', 'pct'], ['Not met', 'int'], ['Last met in period', 'text'], ['Last visit', 'text'], ['Next visit', 'text']],
                'rows' => array_column($rows, 'row'),
                'totals' => ['Total', '', '', '', $shownTarget, $shownMet, $shownTarget ? self::pct($shownCredited, $shownTarget) : null, '', '', '', ''],
                'empty' => 'No active doctors match these filters.',
            ]],
        ];
    }
}
