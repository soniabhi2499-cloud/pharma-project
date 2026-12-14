<?php

namespace Tests\Feature\Visits;

use App\Enums\PlanItemStatus;
use App\Models\BeatPlan;
use App\Models\BeatPlanItem;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\User;
use Tests\TestCase;

class BeatPlanTest extends TestCase
{
    private User $rep;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rep = $this->executive();
        $this->today = today()->toDateString();
    }

    private function doctor(array $attributes = []): Doctor
    {
        return Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id] + $attributes);
    }

    /** @return list<BeatPlanItem> */
    private function plan(array $keys, ?string $date = null): array
    {
        $date ??= $this->today;
        $this->actingAs($this->rep)->post("/beat-plans/{$date}/items", ['contacts' => $keys])->assertSessionHasNoErrors();

        return BeatPlan::where('user_id', $this->rep->id)->whereDate('plan_date', $date)->firstOrFail()->items()->get()->all();
    }

    public function test_contacts_are_added_once_and_can_be_reordered(): void
    {
        $a = $this->doctor(['name' => 'Dr. Alpha']);
        $b = $this->doctor(['name' => 'Dr. Beta']);
        $stockist = Customer::factory()->create(['workspace_id' => $this->rep->workspace_id]);

        $this->actingAs($this->rep)->get("/beat-plans/{$this->today}")->assertOk()->assertSee('Nothing planned');

        $items = $this->plan(["doctor:{$a->id}", "doctor:{$b->id}", "customer:{$stockist->id}", "doctor:{$a->id}"]);
        $this->assertCount(3, $items);
        $this->assertCount(3, $this->plan(["doctor:{$a->id}"])); // already planned

        $this->actingAs($this->rep)->patch("/plan-items/{$items[1]->id}/move", ['direction' => 'up']);
        $order = BeatPlanItem::with(['doctor', 'customer'])->orderBy('sequence')->get()->map->contactName()->all();
        $this->assertSame(['Dr. Beta', 'Dr. Alpha', $stockist->firm_name], $order);

        $this->actingAs($this->rep)->get("/beat-plans/{$this->today}")->assertSeeInOrder(['Dr. Beta', 'Dr. Alpha']);
    }

    public function test_logging_a_visit_from_the_plan_completes_the_item(): void
    {
        $doctor = $this->doctor();
        [$item] = $this->plan(["doctor:{$doctor->id}"]);

        $this->actingAs($this->rep)->get("/visits/create?plan_item={$item->id}")->assertOk()->assertSee($doctor->name);

        $this->actingAs($this->rep)->post('/visits', [
            'contact' => "doctor:{$doctor->id}",
            'beat_plan_item_id' => $item->id,
            'visited_at' => now()->format('Y-m-d\TH:i'),
            'purpose' => 'promotion',
            'outcome' => 'promotion',
        ])->assertRedirect(route('beat-plans.show', $this->today));

        $item->refresh();
        $this->assertSame(PlanItemStatus::Completed, $item->status);
        $this->assertNotNull($item->visit_id);
    }

    public function test_unplanned_visit_is_matched_to_the_plan_and_attempts_count_as_missed(): void
    {
        $met = $this->doctor();
        $absent = $this->doctor();
        [$metItem, $absentItem] = $this->plan(["doctor:{$met->id}", "doctor:{$absent->id}"]);
        $other = $this->doctor(['name' => 'Dr. Walk In']);

        foreach ([[$met, 'promotion'], [$absent, 'not_available'], [$other, 'promotion']] as [$doctor, $outcome]) {
            $this->actingAs($this->rep)->post('/visits', [
                'contact' => "doctor:{$doctor->id}", 'visited_at' => now()->format('Y-m-d\TH:i'),
                'purpose' => 'promotion', 'outcome' => $outcome,
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(PlanItemStatus::Completed, $metItem->fresh()->status);
        $this->assertSame(PlanItemStatus::Missed, $absentItem->fresh()->status);

        $this->actingAs($this->rep)->get("/beat-plans/{$this->today}")
            ->assertViewHas('counts', fn ($c) => $c['planned_total'] === 2 && $c['completed'] === 1 && $c['missed'] === 1 && $c['unplanned'] === 1)
            ->assertSee('Dr. Walk In');
    }

    public function test_missed_and_rescheduled_items(): void
    {
        $a = $this->doctor();
        $b = $this->doctor(['name' => 'Dr. Later']);
        [$itemA, $itemB] = $this->plan(["doctor:{$a->id}", "doctor:{$b->id}"]);
        $tomorrow = today()->addDay()->toDateString();

        $this->actingAs($this->rep)->patch("/plan-items/{$itemA->id}/missed", ['reason' => 'Clinic closed'])->assertSessionHasNoErrors();
        $this->actingAs($this->rep)->patch("/plan-items/{$itemB->id}/reschedule", ['date' => $tomorrow])->assertSessionHasNoErrors();
        $this->actingAs($this->rep)->patch("/plan-items/{$itemB->id}/reschedule", ['date' => $tomorrow])->assertSessionHas('error');
        $this->actingAs($this->rep)->patch("/plan-items/{$itemA->id}/reschedule", ['date' => today()->subDay()->toDateString()])->assertSessionHas('error');

        $this->assertSame(PlanItemStatus::Missed, $itemA->fresh()->status);
        $this->assertSame('Clinic closed', $itemA->fresh()->remarks);
        $this->assertSame(PlanItemStatus::Rescheduled, $itemB->fresh()->status);

        $this->actingAs($this->rep)->get("/beat-plans/{$tomorrow}")->assertSee('Dr. Later');
        $this->actingAs($this->rep)->get('/beat-plans')->assertOk()->assertViewHas('days', function ($days) use ($tomorrow) {
            $byDate = collect($days)->keyBy(fn ($d) => $d['date']->toDateString());
            $todayCounts = $byDate[$this->today]['counts'];

            return $todayCounts['missed'] === 1 && $todayCounts['rescheduled'] === 1
                && (! $byDate->has($tomorrow) || $byDate[$tomorrow]['counts']['planned'] === 1);
        });
    }

    public function test_plan_can_be_copied_and_quick_added(): void
    {
        $a = $this->doctor();
        $b = $this->doctor();
        $this->plan(["doctor:{$a->id}", "doctor:{$b->id}"]);
        $nextWeek = today()->addWeek()->toDateString();

        $this->actingAs($this->rep)->post("/beat-plans/{$this->today}/copy", ['target_date' => $nextWeek])
            ->assertRedirect(route('beat-plans.show', $nextWeek));
        $this->actingAs($this->rep)->post("/beat-plans/{$this->today}/copy", ['target_date' => $this->today])->assertSessionHasErrors('target_date');

        $c = $this->doctor();
        $this->actingAs($this->rep)->from("/doctors/{$c->id}")->post('/beat-plans/add', ['contact' => "doctor:{$c->id}", 'date' => $nextWeek])
            ->assertRedirect("/doctors/{$c->id}");

        $copied = BeatPlan::whereDate('plan_date', $nextWeek)->firstOrFail()->items()->get();
        $this->assertSame(["doctor:{$a->id}", "doctor:{$b->id}", "doctor:{$c->id}"], $copied->map->contactKey()->all());
    }

    public function test_only_the_owner_or_an_admin_can_change_a_plan(): void
    {
        $doctor = $this->doctor();
        [$item] = $this->plan(["doctor:{$doctor->id}"]);

        $colleague = $this->executive(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($colleague)->patch("/plan-items/{$item->id}/missed")->assertForbidden();
        $this->actingAs($colleague)->get("/beat-plans/{$this->today}?user_id={$this->rep->id}")->assertOk()
            ->assertSee($doctor->name)->assertDontSee('Add to plan');
        $this->actingAs($colleague)->post("/beat-plans/{$this->today}/items?user_id={$this->rep->id}", ['contacts' => ["doctor:{$doctor->id}"]])->assertForbidden();

        $admin = $this->admin(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($admin)->patch("/plan-items/{$item->id}/missed")->assertSessionHasNoErrors();
        $this->assertSame(PlanItemStatus::Missed, $item->fresh()->status);

        $stranger = $this->admin();
        $this->actingAs($stranger)->patch("/plan-items/{$item->id}/move", ['direction' => 'up'])->assertNotFound();
        $this->actingAs($stranger)->get("/beat-plans/{$this->today}?user_id={$this->rep->id}")->assertNotFound();
    }
}
