<?php

namespace App\Services\Visits;

use App\Enums\PlanItemStatus;
use App\Models\BeatPlan;
use App\Models\BeatPlanItem;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\User;
use App\Support\Contacts;
use Illuminate\Support\Facades\DB;

class BeatPlanService
{
    /** The user's plan for a day, created when it does not exist yet. */
    public function planFor(User $user, string $date): BeatPlan
    {
        return BeatPlan::where('user_id', $user->id)->whereDate('plan_date', $date)->first()
            ?? BeatPlan::create(['user_id' => $user->id, 'plan_date' => $date]);
    }

    /**
     * Appends contacts to the plan, skipping any already planned (and not yet visited) that day.
     *
     * @param  list<Doctor|Customer>  $contacts
     * @return int number of contacts added
     */
    public function addContacts(BeatPlan $plan, array $contacts): int
    {
        return DB::transaction(function () use ($plan, $contacts) {
            $alreadyPlanned = $plan->items()->where('status', PlanItemStatus::Planned)->get()
                ->map->contactKey()->all();
            $sequence = (int) $plan->items()->max('sequence');
            $added = 0;

            foreach ($contacts as $contact) {
                $key = Contacts::key($contact);
                if (in_array($key, $alreadyPlanned, true)) {
                    continue;
                }

                $item = new BeatPlanItem(['sequence' => ++$sequence]);
                $item->forceFill(Contacts::columns($contact) + ['beat_plan_id' => $plan->id, 'workspace_id' => $plan->workspace_id]);
                $item->save();

                $alreadyPlanned[] = $key;
                $added++;
            }

            return $added;
        });
    }

    /** Swaps the item with its neighbour above ("up") or below ("down"). */
    public function move(BeatPlanItem $item, string $direction): void
    {
        DB::transaction(function () use ($item, $direction) {
            $neighbour = BeatPlanItem::query()
                ->where('beat_plan_id', $item->beat_plan_id)
                ->where('sequence', $direction === 'up' ? '<' : '>', $item->sequence)
                ->orderBy('sequence', $direction === 'up' ? 'desc' : 'asc')
                ->lockForUpdate()
                ->first();

            if ($neighbour) {
                [$item->sequence, $neighbour->sequence] = [$neighbour->sequence, $item->sequence];
                $item->save();
                $neighbour->save();
            }
        });
    }

    public function markMissed(BeatPlanItem $item, ?string $reason): void
    {
        $item->forceFill(['status' => PlanItemStatus::Missed, 'remarks' => $reason])->save();
    }

    /** Marks the item rescheduled and adds the same contact to the plan for the new date. */
    public function reschedule(BeatPlanItem $item, string $date, ?string $reason): BeatPlan
    {
        return DB::transaction(function () use ($item, $date, $reason) {
            $item->forceFill([
                'status' => PlanItemStatus::Rescheduled,
                'rescheduled_to' => $date,
                'remarks' => $reason,
            ])->save();

            $target = $this->planFor($item->plan->user, $date);
            $this->addContacts($target, [$item->contact()]);

            return $target;
        });
    }

    /** Copies every contact of the plan to another date's plan, in the same order. */
    public function copy(BeatPlan $plan, string $date): int
    {
        $target = $this->planFor($plan->user, $date);
        if ($plan->territory_id && ! $target->territory_id) {
            $target->update(['territory_id' => $plan->territory_id]);
        }

        $contacts = $plan->items()->with(['doctor', 'customer'])->get()->map->contact()->filter()->values()->all();

        return $this->addContacts($target, $contacts);
    }
}
