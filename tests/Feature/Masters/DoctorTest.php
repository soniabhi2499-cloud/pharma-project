<?php

namespace Tests\Feature\Masters;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Product;
use Tests\TestCase;

class DoctorTest extends TestCase
{
    public function test_doctor_is_added_with_products_and_stockist(): void
    {
        $rep = $this->executive();
        $ws = ['workspace_id' => $rep->workspace_id];
        [$p1, $p2] = Product::factory()->count(2)->create($ws);
        $stockist = Customer::factory()->create($ws);

        $this->actingAs($rep)->get('/doctors/create')->assertOk()->assertSee($p1->name);

        $this->actingAs($rep)->post('/doctors', [
            'name' => 'Dr. Anita Sharma',
            'speciality' => 'Gynaecologist',
            'category' => 'a',
            'visit_frequency' => 2,
            'visiting_days' => ['mon', 'thu'],
            'visit_time_from' => '17:00',
            'visit_time_to' => '20:00',
            'preferred_stockist_id' => $stockist->id,
            'product_ids' => [$p1->id, $p2->id],
        ])->assertSessionHasNoErrors();

        $doctor = Doctor::firstOrFail();
        $this->assertSame('DR-0001', $doctor->code);
        $this->assertSame('A', $doctor->category->value);
        $this->assertSame(['mon', 'thu'], $doctor->visiting_days);
        $this->assertEqualsCanonicalizing([$p1->id, $p2->id], $doctor->products->pluck('id')->all());
        $this->assertTrue(AuditLog::where('event', 'products_mapped')->where('auditable_id', $doctor->id)->exists());

        $this->actingAs($rep)->get("/doctors/{$doctor->id}")->assertOk()
            ->assertSee('Mon, Thu')->assertSee('05:00 PM')->assertSee($stockist->firm_name)->assertSee($p2->name);
        $this->actingAs($rep)->get("/customers/{$stockist->id}")->assertSee('Dr. Anita Sharma');
        $this->actingAs($rep)->get("/products/{$p1->id}")->assertSee('Dr. Anita Sharma');
    }

    public function test_update_can_clear_days_and_products(): void
    {
        $rep = $this->executive();
        $doctor = Doctor::factory()->create(['workspace_id' => $rep->workspace_id, 'visiting_days' => ['mon']]);
        $doctor->products()->attach(Product::factory()->create(['workspace_id' => $rep->workspace_id]));

        $this->actingAs($rep)->get("/doctors/{$doctor->id}/edit")->assertOk();
        $this->actingAs($rep)->put("/doctors/{$doctor->id}", ['name' => $doctor->name])->assertSessionHasNoErrors();

        $doctor->refresh();
        $this->assertNull($doctor->visiting_days);
        $this->assertCount(0, $doctor->products);
    }

    public function test_invalid_links_are_rejected(): void
    {
        $rep = $this->executive();
        $chemist = Customer::factory()->chemist()->create(['workspace_id' => $rep->workspace_id]);
        $foreignProduct = Product::factory()->create();

        $this->actingAs($rep)->post('/doctors', [
            'name' => 'Dr. X',
            'preferred_stockist_id' => $chemist->id,
            'product_ids' => [$foreignProduct->id],
            'visiting_days' => ['funday'],
            'visit_time_from' => '18:00',
            'visit_time_to' => '10:00',
        ])->assertSessionHasErrors(['preferred_stockist_id', 'product_ids.0', 'visiting_days.0', 'visit_time_to']);

        $this->assertSame(0, Doctor::count());
    }

    public function test_list_filters_and_isolation(): void
    {
        $rep = $this->executive();
        Doctor::factory()->create(['workspace_id' => $rep->workspace_id, 'name' => 'Dr. Mehta', 'category' => 'A']);
        Doctor::factory()->create(['workspace_id' => $rep->workspace_id, 'name' => 'Dr. Verma', 'category' => 'C']);
        $foreign = Doctor::factory()->create(['name' => 'Dr. Outsider']);

        $this->actingAs($rep)->get('/doctors?category=A')->assertSee('Dr. Mehta')->assertDontSee('Dr. Verma');
        $this->actingAs($rep)->get('/doctors')->assertDontSee('Dr. Outsider');
        $this->actingAs($rep)->get("/doctors/{$foreign->id}")->assertNotFound();
    }
}
