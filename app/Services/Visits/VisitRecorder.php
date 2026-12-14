<?php

namespace App\Services\Visits;

use App\Enums\PlanItemStatus;
use App\Enums\VisitOutcome;
use App\Models\BeatPlanItem;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\User;
use App\Models\Visit;
use App\Support\Audit;
use App\Support\Contacts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Saves a visit and everything that follows from it: product discussion lines, closing older
 * follow-ups, linking the matching beat plan item, and the contact's visit statistics.
 */
class VisitRecorder
{
    public function __construct(private ContactVisitStats $stats) {}

    /**
     * @param  array<string, mixed>  $data  validated visit fields
     * @param  list<array{product_id: int, samples_qty?: ?int, interest?: ?string, demand_qty?: ?int}>  $products
     */
    public function create(User $user, Doctor|Customer $contact, array $data, array $products, ?BeatPlanItem $planItem = null): Visit
    {
        return DB::transaction(function () use ($user, $contact, $data, $products, $planItem) {
            $visit = new Visit($data);
            $visit->forceFill(Contacts::columns($contact) + [
                'user_id' => $user->id,
                'is_successful' => VisitOutcome::from($data['outcome'])->isSuccessful(),
            ]);
            $visit->save();

            $this->syncProducts($visit, $products);
            $this->closeEarlierFollowUps($visit, $contact);
            $this->linkPlanItem($visit, $planItem);
            $this->stats->refresh($contact);

            return $visit;
        });
    }

    public function update(Visit $visit, Doctor|Customer $contact, array $data, array $products): Visit
    {
        return DB::transaction(function () use ($visit, $contact, $data, $products) {
            $previousContact = $visit->contact();
            $previousItem = $visit->planItem;

            $visit->fill($data);
            $visit->forceFill(Contacts::columns($contact) + [
                'is_successful' => VisitOutcome::from($data['outcome'])->isSuccessful(),
            ]);
            $visit->save();

            $this->syncProducts($visit, $products);
            if ($visit->is_successful) {
                $this->closeEarlierFollowUps($visit, $contact);
            }

            // Re-link the plan item: keep the same one when it is still for this contact and day.
            if ($previousItem) {
                $previousItem->forceFill(['status' => PlanItemStatus::Planned, 'visit_id' => null])->save();
            }
            $this->linkPlanItem($visit, $previousItem);

            $this->stats->refresh($contact);
            if ($previousContact && ! $previousContact->is($contact)) {
                $this->stats->refresh($previousContact);
            }

            return $visit;
        });
    }

    /** Marks a follow-up as handled without a new visit. */
    public function closeFollowUp(Visit $visit): void
    {
        $visit->forceFill(['follow_up_closed_at' => now()])->save();
        Audit::record('follow_up_closed', $visit, null, ['next_follow_up_date' => $visit->next_follow_up_date?->toDateString()]);
        $this->stats->refresh($visit->contact());
    }

    public function changeFollowUpDate(Visit $visit, string $date): void
    {
        $visit->update(['next_follow_up_date' => $date]);
        $this->stats->refresh($visit->contact());
    }

    private function syncProducts(Visit $visit, array $products): void
    {
        $rows = [];
        foreach ($products as $line) {
            $rows[(int) $line['product_id']] = [
                'samples_qty' => (int) ($line['samples_qty'] ?? 0),
                'interest' => $line['interest'] ?? null,
                'demand_qty' => $line['demand_qty'] ?? null,
            ];
        }
        $visit->products()->sync($rows);
    }

    /** A meeting settles follow-ups raised by earlier visits to the same contact. Attempts do not. */
    private function closeEarlierFollowUps(Visit $visit, Doctor|Customer $contact): void
    {
        if (! $visit->is_successful) {
            return;
        }

        Visit::query()->forContact($contact)->openFollowUps()
            ->whereKeyNot($visit->id)
            ->where('visited_at', '<=', $visit->visited_at)
            ->update(['follow_up_closed_at' => now(), 'follow_up_closed_by_visit_id' => $visit->id]);
    }

    /**
     * Uses the given plan item when it matches, otherwise the first still-planned item for this
     * contact on the visit's day in the visiting user's plan.
     */
    private function linkPlanItem(Visit $visit, ?BeatPlanItem $preferred): void
    {
        $day = Carbon::parse($visit->visited_at)->toDateString();

        $matches = fn (BeatPlanItem $item) => $item->contactKey() === $visit->contactKey()
            && $item->plan->plan_date->toDateString() === $day
            && $item->plan->user_id === $visit->user_id;

        $item = $preferred?->loadMissing('plan');
        if (! $item || ! $matches($item) || $item->visit_id !== null) {
            $item = BeatPlanItem::query()
                ->where('contact_type', $visit->contact_type)
                ->where($visit->doctor_id ? 'doctor_id' : 'customer_id', $visit->doctor_id ?? $visit->customer_id)
                ->where('status', PlanItemStatus::Planned)
                ->whereNull('visit_id')
                ->whereHas('plan', fn ($q) => $q->whereDate('plan_date', $day)->where('user_id', $visit->user_id))
                ->orderBy('sequence')
                ->first();
        }

        $item?->forceFill([
            'visit_id' => $visit->id,
            'status' => $visit->is_successful ? PlanItemStatus::Completed : PlanItemStatus::Missed,
        ])->save();
    }
}
