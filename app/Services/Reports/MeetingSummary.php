<?php

namespace App\Services\Reports;

use App\Enums\ContactType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MeetingSummary
{
    /**
     * Meetings (completed visits) are counted apart from unsuccessful attempts, and total meetings
     * apart from unique contacts met: two visits to one doctor are two meetings, one doctor.
     *
     * @param  Builder  $query  visits already filtered (period, user, type…)
     * @return array<string, mixed>
     */
    public static function of(Builder $query): array
    {
        $met = (clone $query)->where('is_successful', true);

        $byType = (clone $met)->toBase()->select('contact_type', DB::raw('COUNT(*) as meetings'))
            ->groupBy('contact_type')->pluck('meetings', 'contact_type');

        $uniqueByType = (clone $met)->toBase()
            ->select('contact_type', DB::raw('COUNT(DISTINCT COALESCE(doctor_id, 0) * 1000000000 + COALESCE(customer_id, 0)) as contacts'))
            ->groupBy('contact_type')->pluck('contacts', 'contact_type');

        $uniqueDoctors = (clone $met)->whereNotNull('doctor_id')->distinct()->count('doctor_id');
        $uniqueCustomers = (clone $met)->whereNotNull('customer_id')->distinct()->count('customer_id');

        return [
            'meetings' => (int) $byType->sum(),
            'unique_contacts' => $uniqueDoctors + $uniqueCustomers,
            'unique_doctors' => $uniqueDoctors,
            'unique_customers' => $uniqueCustomers,
            'attempts' => (clone $query)->where('is_successful', false)->count(),
            'by_type' => collect(ContactType::cases())->mapWithKeys(fn (ContactType $t) => [$t->label() => (int) ($byType[$t->value] ?? 0)])->all(),
            'unique_by_type' => collect(ContactType::cases())->mapWithKeys(fn (ContactType $t) => [$t->label() => (int) ($uniqueByType[$t->value] ?? 0)])->all(),
        ];
    }
}
