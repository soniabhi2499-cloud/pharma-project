<?php

namespace Tests\Feature\Masters;

use App\Models\Customer;
use App\Models\Territory;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    public function test_executive_adds_customer_with_generated_code(): void
    {
        $rep = $this->executive();
        $territory = Territory::factory()->create(['workspace_id' => $rep->workspace_id]);

        $this->actingAs($rep)->get('/customers/create')->assertOk();

        $response = $this->actingAs($rep)->post('/customers', [
            'type' => 'stockist',
            'firm_name' => 'Shree Medical Agencies',
            'phone' => '9876543210',
            'territory_id' => $territory->id,
            'gstin' => '23aaicg5510g1zz',
            'credit_days' => 45,
        ])->assertSessionHasNoErrors();

        $customer = Customer::firstOrFail();
        $response->assertRedirect("/customers/{$customer->id}");
        $this->assertSame('CU-0001', $customer->code);
        $this->assertSame($rep->workspace_id, $customer->workspace_id);
        $this->assertSame('23AAICG5510G1ZZ', $customer->gstin);

        $this->actingAs($rep)->post('/customers', ['type' => 'chemist', 'firm_name' => 'Second', 'credit_days' => 0]);
        $this->assertSame('CU-0002', Customer::where('firm_name', 'Second')->value('code'));
    }

    public function test_codes_are_unique_per_workspace_only(): void
    {
        $rep = $this->executive();
        Customer::factory()->create(['workspace_id' => $rep->workspace_id, 'code' => 'STK1']);
        Customer::factory()->create(['code' => 'OTHER1']); // another workspace

        $this->actingAs($rep)->post('/customers', ['code' => 'stk1', 'type' => 'stockist', 'firm_name' => 'X', 'credit_days' => 30])
            ->assertSessionHasErrors('code');

        $this->actingAs($rep)->post('/customers', ['code' => 'OTHER1', 'type' => 'stockist', 'firm_name' => 'Y', 'credit_days' => 30])
            ->assertSessionHasNoErrors();
    }

    public function test_territory_of_another_workspace_is_rejected(): void
    {
        $rep = $this->executive();
        $foreign = Territory::factory()->create();

        $this->actingAs($rep)->post('/customers', [
            'type' => 'stockist', 'firm_name' => 'X', 'credit_days' => 30, 'territory_id' => $foreign->id,
        ])->assertSessionHasErrors('territory_id');
    }

    public function test_list_search_and_archive(): void
    {
        $rep = $this->executive();
        $ws = ['workspace_id' => $rep->workspace_id];
        $alpha = Customer::factory()->create($ws + ['firm_name' => 'Alpha Pharma']);
        $beta = Customer::factory()->chemist()->create($ws + ['firm_name' => 'Beta Chemists']);

        $this->actingAs($rep)->get('/customers?q=alpha')->assertSee('Alpha Pharma')->assertDontSee('Beta Chemists');
        $this->actingAs($rep)->get('/customers?type=chemist')->assertSee('Beta Chemists')->assertDontSee('Alpha Pharma');

        $this->actingAs($rep)->patch("/customers/{$alpha->id}/status")->assertRedirect();
        $this->assertFalse($alpha->fresh()->is_active);

        $this->actingAs($rep)->get('/customers')->assertSee('Alpha Pharma archived.') // flash message
            ->assertDontSee(route('customers.show', $alpha))->assertSee(route('customers.show', $beta));
        $this->actingAs($rep)->get('/customers?status=inactive')->assertSee('Alpha Pharma');
        $this->actingAs($rep)->get("/customers/{$alpha->id}")->assertOk()->assertSee('Archived');
    }

    public function test_other_workspace_customer_is_not_found(): void
    {
        $rep = $this->executive();
        $foreign = Customer::factory()->create();

        $this->actingAs($rep)->get("/customers/{$foreign->id}")->assertNotFound();
        $this->actingAs($rep)->get("/customers/{$foreign->id}/edit")->assertNotFound();
        $this->actingAs($rep)->put("/customers/{$foreign->id}", ['type' => 'stockist', 'firm_name' => 'Hacked', 'credit_days' => 1])->assertNotFound();
        $this->actingAs($rep)->patch("/customers/{$foreign->id}/status")->assertNotFound();
        $this->actingAs($rep)->get('/customers')->assertDontSee($foreign->firm_name);

        $this->assertTrue($foreign->fresh()->is_active);
    }

    public function test_back_office_can_view_but_not_change(): void
    {
        $user = $this->backOffice();
        $customer = Customer::factory()->create(['workspace_id' => $user->workspace_id]);

        $this->actingAs($user)->get('/customers')->assertOk()->assertSee($customer->firm_name)->assertDontSee('Add customer');
        $this->actingAs($user)->get("/customers/{$customer->id}")->assertOk();
        $this->actingAs($user)->get('/customers/create')->assertForbidden();
        $this->actingAs($user)->patch("/customers/{$customer->id}/status")->assertForbidden();
        $this->actingAs($user)->get('/import/customers')->assertForbidden();
    }

    public function test_changes_show_in_history(): void
    {
        $rep = $this->executive();
        $customer = Customer::factory()->create(['workspace_id' => $rep->workspace_id, 'credit_days' => 30]);

        $this->actingAs($rep)->put("/customers/{$customer->id}", [
            'type' => 'stockist', 'firm_name' => $customer->firm_name, 'credit_days' => 60,
        ])->assertSessionHasNoErrors();

        $this->actingAs($rep)->get("/customers/{$customer->id}")->assertSee('Changed: Credit Days');
    }
}
