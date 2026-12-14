<?php

namespace Tests\Feature\Visits;

use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use Tests\TestCase;

class VisitTest extends TestCase
{
    private function payload(string $contact, array $overrides = []): array
    {
        return array_merge([
            'contact' => $contact,
            'visited_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'purpose' => 'promotion',
            'outcome' => 'promotion',
        ], $overrides);
    }

    private function log(User $user, string $contact, array $overrides = []): Visit
    {
        $this->actingAs($user)->post('/visits', $this->payload($contact, $overrides))->assertSessionHasNoErrors();

        return Visit::latest('id')->firstOrFail();
    }

    public function test_logging_a_visit_records_products_and_updates_the_doctor(): void
    {
        $rep = $this->executive();
        $doctor = Doctor::factory()->create(['workspace_id' => $rep->workspace_id, 'visit_frequency' => 2]);
        $product = Product::factory()->create(['workspace_id' => $rep->workspace_id]);
        $doctor->products()->attach($product);

        // The doctor's mapped product is prefilled.
        $this->actingAs($rep)->get("/visits/create?contact=doctor:{$doctor->id}")->assertOk()
            ->assertSee('value="'.$product->id.'" selected', false);

        $followUp = now()->addDays(5)->toDateString();
        $visit = $this->log($rep, "doctor:{$doctor->id}", [
            'outcome' => 'interest',
            'next_follow_up_date' => $followUp,
            'notes' => 'Asked for literature',
            'products' => [
                ['product_id' => $product->id, 'samples_qty' => 2, 'interest' => 'high', 'demand_qty' => 50],
                ['product_id' => '', 'samples_qty' => ''], // blank row is ignored
            ],
        ]);

        $this->assertTrue($visit->is_successful);
        $this->assertSame('doctor', $visit->contact_type);
        $this->assertSame($rep->id, $visit->user_id);
        $pivot = $visit->products->first()->pivot;
        $this->assertSame([2, 'high', 50], [(int) $pivot->samples_qty, $pivot->interest, (int) $pivot->demand_qty]);

        $doctor->refresh();
        $this->assertNotNull($doctor->last_visit_at);
        $this->assertSame($followUp, $doctor->next_visit_date->toDateString());

        $this->actingAs($rep)->get("/visits/{$visit->id}")->assertOk()->assertSee('Asked for literature')->assertSee($product->name);
        $this->actingAs($rep)->get("/doctors/{$doctor->id}")->assertSee('Follow-up due');
        $this->actingAs($rep)->get('/follow-ups?when=all')->assertSee($doctor->name);
    }

    public function test_repeat_visits_count_two_meetings_one_unique_doctor(): void
    {
        $rep = $this->executive();
        $doctor = Doctor::factory()->create(['workspace_id' => $rep->workspace_id]);
        $chemist = Customer::factory()->chemist()->create(['workspace_id' => $rep->workspace_id]);

        $this->log($rep, "doctor:{$doctor->id}", ['visited_at' => now()->subDays(2)->format('Y-m-d\TH:i')]);
        $this->log($rep, "doctor:{$doctor->id}");
        $this->log($rep, "customer:{$chemist->id}", ['outcome' => 'not_available']);

        $this->actingAs($rep)->get('/visits')->assertOk()->assertViewHas('summary', function (array $s) {
            return $s['meetings'] === 2 && $s['unique_contacts'] === 1 && $s['unique_doctors'] === 1
                && $s['attempts'] === 1 && $s['by_type']['Doctor'] === 2 && $s['by_type']['Chemist'] === 0;
        });

        // An unsuccessful attempt does not count as the customer's last visit.
        $this->assertNull($chemist->fresh()->last_visit_at);
    }

    public function test_a_meeting_closes_earlier_follow_ups_but_an_attempt_does_not(): void
    {
        $rep = $this->executive();
        $doctor = Doctor::factory()->create(['workspace_id' => $rep->workspace_id]);
        $key = "doctor:{$doctor->id}";

        $first = $this->log($rep, $key, [
            'visited_at' => now()->subDays(3)->format('Y-m-d\TH:i'),
            'next_follow_up_date' => now()->subDay()->toDateString(),
        ]);

        $this->log($rep, $key, ['outcome' => 'not_available']);
        $this->assertTrue($first->fresh()->hasOpenFollowUp());

        $meeting = $this->log($rep, $key);
        $first->refresh();
        $this->assertFalse($first->hasOpenFollowUp());
        $this->assertSame($meeting->id, $first->follow_up_closed_by_visit_id);
        $this->assertNull($doctor->fresh()->next_visit_date);
    }

    public function test_follow_up_can_be_marked_done_or_moved(): void
    {
        $rep = $this->executive();
        $doctor = Doctor::factory()->create(['workspace_id' => $rep->workspace_id]);
        $visit = $this->log($rep, "doctor:{$doctor->id}", ['next_follow_up_date' => now()->addDay()->toDateString()]);

        $newDate = now()->addDays(10)->toDateString();
        $this->actingAs($rep)->patch("/visits/{$visit->id}/follow-up", ['action' => 'reschedule', 'date' => $newDate])->assertSessionHasNoErrors();
        $this->assertSame($newDate, $visit->fresh()->next_follow_up_date->toDateString());
        $this->assertSame($newDate, $doctor->fresh()->next_visit_date->toDateString());

        $this->actingAs($rep)->patch("/visits/{$visit->id}/follow-up", ['action' => 'done'])->assertSessionHasNoErrors();
        $this->assertFalse($visit->fresh()->hasOpenFollowUp());
        $this->actingAs($rep)->get('/follow-ups?when=all')->assertViewHas('followUps', fn ($page) => $page->total() === 0);
        $this->actingAs($rep)->patch("/visits/{$visit->id}/follow-up", ['action' => 'done'])->assertNotFound();
    }

    public function test_invalid_visits_are_rejected(): void
    {
        $rep = $this->executive();
        $ws = ['workspace_id' => $rep->workspace_id];
        $doctor = Doctor::factory()->create($ws);
        $archived = Doctor::factory()->create($ws);
        $archived->forceFill(['is_active' => false])->save();
        $product = Product::factory()->create($ws);
        $foreignDoctor = Doctor::factory()->create();
        $foreignProduct = Product::factory()->create();

        $this->actingAs($rep)->post('/visits', $this->payload("doctor:{$doctor->id}", [
            'visited_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'next_follow_up_date' => now()->subDays(2)->toDateString(),
            'products' => [['product_id' => $product->id], ['product_id' => $product->id], ['product_id' => $foreignProduct->id]],
        ]))->assertSessionHasErrors(['visited_at', 'next_follow_up_date', 'products.0.product_id', 'products.2.product_id']);

        $this->actingAs($rep)->post('/visits', $this->payload("doctor:{$foreignDoctor->id}"))->assertSessionHasErrors('contact');
        $this->actingAs($rep)->post('/visits', $this->payload("doctor:{$archived->id}"))->assertSessionHasErrors('contact');
        $this->actingAs($rep)->post('/visits', $this->payload('nonsense'))->assertSessionHasErrors('contact');

        $this->assertSame(0, Visit::count());
    }

    public function test_editing_a_visit_moves_it_to_another_contact(): void
    {
        $rep = $this->executive();
        $ws = ['workspace_id' => $rep->workspace_id];
        $wrong = Doctor::factory()->create($ws);
        $right = Doctor::factory()->create($ws);
        $visit = $this->log($rep, "doctor:{$wrong->id}");

        $this->actingAs($rep)->get("/visits/{$visit->id}/edit")->assertOk();
        $this->actingAs($rep)->put("/visits/{$visit->id}", $this->payload("doctor:{$right->id}"))->assertSessionHasNoErrors();

        $this->assertSame($right->id, $visit->fresh()->doctor_id);
        $this->assertNull($wrong->fresh()->last_visit_at);
        $this->assertNotNull($right->fresh()->last_visit_at);
    }

    public function test_visits_are_isolated_and_back_office_is_read_only(): void
    {
        $rep = $this->executive();
        $doctor = Doctor::factory()->create(['workspace_id' => $rep->workspace_id]);
        $visit = $this->log($rep, "doctor:{$doctor->id}");

        $stranger = $this->executive();
        $this->actingAs($stranger)->get("/visits/{$visit->id}")->assertNotFound();
        $this->actingAs($stranger)->get("/visits/{$visit->id}/edit")->assertNotFound();
        $this->actingAs($stranger)->get('/visits')->assertDontSee($doctor->name);

        $backOffice = $this->backOffice(['workspace_id' => $rep->workspace_id]);
        $this->actingAs($backOffice)->get("/visits/{$visit->id}")->assertOk()->assertDontSee('Log another visit');
        $this->actingAs($backOffice)->get('/visits/create')->assertForbidden();
        $this->actingAs($backOffice)->post('/visits', $this->payload("doctor:{$doctor->id}"))->assertForbidden();
    }
}
