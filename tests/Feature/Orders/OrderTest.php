<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use App\Support\DocumentNumber;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OrderTest extends TestCase
{
    private User $rep;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rep = $this->executive();
        $this->customer = Customer::factory()->create(['workspace_id' => $this->rep->workspace_id, 'phone' => '9876543210']);
        $this->product = Product::factory()->create([
            'workspace_id' => $this->rep->workspace_id, 'name' => 'Paracet 500',
            'mrp' => '50.00', 'stockist_rate' => '33.33', 'retailer_rate' => '40.00', 'gst_rate' => '12',
        ]);
    }

    private function payload(array $overrides = [], ?array $lines = null): array
    {
        return array_merge([
            'customer_id' => $this->customer->id,
            'order_date' => today()->toDateString(),
            'expected_dispatch_date' => today()->addDays(2)->toDateString(),
            'lines' => $lines ?? [
                ['product_id' => $this->product->id, 'qty' => 3, 'free_qty' => 1, 'rate' => '33.33', 'discount_percent' => '10'],
            ],
            'action' => 'draft',
        ], $overrides);
    }

    private function book(array $overrides = [], ?array $lines = null, ?User $as = null): Order
    {
        $this->actingAs($as ?? $this->rep)->post('/orders', $this->payload($overrides, $lines))->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_line_and_order_totals_are_computed_on_the_server(): void
    {
        $this->actingAs($this->rep)->get('/orders/create')->assertOk()->assertSee('Paracet 500');

        // Whatever amounts the browser sends are ignored.
        $order = $this->book(['grand_total' => '1.00']);

        $this->assertSame(OrderStatus::Draft, $order->status);
        $this->assertNull($order->order_number);
        $line = $order->lines()->first();
        $this->assertSame(['99.99', '10.00', '89.99', '10.80', '100.79'], [
            $line->gross_amount, $line->discount_amount, $line->taxable_amount, $line->tax_amount, $line->line_total,
        ]);
        $this->assertSame(1, $line->free_qty);
        $this->assertSame(['99.99', '10.00', '89.99', '10.80', '100.79', '100.79'], [
            $order->gross_total, $order->discount_total, $order->taxable_total, $order->tax_total, $order->grand_total, $order->net_total,
        ]);
    }

    public function test_lines_keep_a_snapshot_of_the_product(): void
    {
        $order = $this->book(['action' => 'confirm']);

        $this->product->update(['name' => 'Renamed', 'gst_rate' => '18', 'stockist_rate' => '20.00']);

        $line = $order->lines()->first();
        $this->assertSame(['Paracet 500', '12.00', '33.33', '100.79'], [$line->product_name, $line->gst_rate, $line->rate, $line->line_total]);
        $this->actingAs($this->rep)->get("/orders/{$order->id}")->assertOk()->assertSee('Paracet 500')->assertDontSee('Renamed');
    }

    public function test_confirming_assigns_gap_free_numbers_per_financial_year(): void
    {
        $fy = DocumentNumber::financialYear(today());

        $first = $this->book(['action' => 'confirm']);
        $draft = $this->book();
        $second = $this->book(['action' => 'confirm']);

        $this->assertSame("SO/{$fy}/0001", $first->order_number);
        $this->assertSame(OrderStatus::Confirmed, $first->status);
        $this->assertNotNull($first->confirmed_at);
        $this->assertSame("SO/{$fy}/0002", $second->order_number, 'Drafts do not use up a number.');

        // A draft is confirmed later, with the workspace prefix in force at that time.
        $this->rep->workspace->update(['order_prefix' => 'MK']);
        $this->actingAs($this->rep)->post("/orders/{$draft->id}/confirm", ['lock_version' => $draft->lock_version])
            ->assertRedirect("/orders/{$draft->id}");
        $this->assertSame("MK/{$fy}/0003", $draft->fresh()->order_number);

        // Confirming twice is refused.
        $this->actingAs($this->rep)->from("/orders/{$draft->id}")->post("/orders/{$draft->id}/confirm")
            ->assertSessionHasErrors('order');
        $this->assertSame("MK/{$fy}/0003", $draft->fresh()->order_number);

        // A backdated order in the previous financial year gets that year's series.
        $old = $this->book(['action' => 'confirm', 'order_date' => '2026-03-31', 'expected_dispatch_date' => null]);
        $this->assertSame('MK/25-26/0001', $old->order_number);
    }

    public function test_financial_year_runs_april_to_march(): void
    {
        $this->assertSame('26-27', DocumentNumber::financialYear(Carbon::parse('2026-04-01')));
        $this->assertSame('26-27', DocumentNumber::financialYear(Carbon::parse('2027-03-31')));
        $this->assertSame('27-28', DocumentNumber::financialYear(Carbon::parse('2027-04-01')));
        $this->assertSame('99-00', DocumentNumber::financialYear(Carbon::parse('2099-12-01')));
    }

    public function test_order_input_is_validated(): void
    {
        $other = Product::factory()->create(); // another workspace
        $archived = Product::factory()->create(['workspace_id' => $this->rep->workspace_id, 'is_active' => false]);
        $archivedCustomer = Customer::factory()->create(['workspace_id' => $this->rep->workspace_id, 'is_active' => false]);
        $foreignCustomer = Customer::factory()->create();
        $line = fn (array $o = []) => array_merge(['product_id' => $this->product->id, 'qty' => 1, 'rate' => '10'], $o);

        $cases = [
            'rate above MRP' => [[], [$line(['rate' => '50.01'])], 'lines.0.rate'],
            'zero quantity' => [[], [$line(['qty' => 0])], 'lines.0.qty'],
            'duplicate product' => [[], [$line(), $line()], 'lines.0.product_id'],
            'other workspace product' => [[], [$line(['product_id' => $other->id])], 'lines.0.product_id'],
            'archived product' => [[], [$line(['product_id' => $archived->id])], 'lines.0.product_id'],
            'no lines' => [[], [['product_id' => '', 'qty' => '']], 'lines'],
            'archived customer' => [['customer_id' => $archivedCustomer->id], null, 'customer_id'],
            'other workspace customer' => [['customer_id' => $foreignCustomer->id], null, 'customer_id'],
            'future order date' => [['order_date' => today()->addDay()->toDateString(), 'expected_dispatch_date' => null], null, 'order_date'],
            'dispatch before order' => [['expected_dispatch_date' => today()->subDay()->toDateString()], null, 'expected_dispatch_date'],
            'too many decimals' => [[], [$line(['rate' => '10.123'])], 'lines.0.rate'],
        ];

        foreach ($cases as $name => [$overrides, $lines, $field]) {
            $this->actingAs($this->rep)->post('/orders', $this->payload($overrides, $lines))
                ->assertSessionHasErrors($field, null, 'default');
        }

        $this->assertSame(0, Order::count());

        // A rate equal to MRP is fine.
        $this->book([], [$line(['rate' => '50'])]);
        $this->assertSame(1, Order::count());
    }

    public function test_drafts_can_be_edited_and_discarded_but_not_once_confirmed(): void
    {
        $second = Product::factory()->create(['workspace_id' => $this->rep->workspace_id, 'mrp' => '100', 'gst_rate' => '5']);
        $order = $this->book();

        $this->actingAs($this->rep)->get("/orders/{$order->id}/edit")->assertOk()->assertSee('data-order-form', false);
        $this->actingAs($this->rep)->put("/orders/{$order->id}", $this->payload([
            'lock_version' => $order->lock_version, 'remarks' => 'Urgent',
        ], [['product_id' => $second->id, 'qty' => 10, 'rate' => '80']]))->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('Urgent', $order->remarks);
        $this->assertSame([$second->id], $order->lines()->pluck('product_id')->all());
        $this->assertSame('840.00', $order->grand_total); // 800 + 5% GST

        // A stale form is rejected.
        $this->actingAs($this->rep)->from("/orders/{$order->id}/edit")->put("/orders/{$order->id}", $this->payload([
            'lock_version' => $order->lock_version - 1,
        ]))->assertSessionHasErrors('order');

        // A draft can be thrown away.
        $this->actingAs($this->rep)->delete("/orders/{$order->id}")->assertRedirect('/orders');
        $this->assertSame(0, Order::count());

        // A confirmed order cannot be discarded or have its lines replaced, only its details changed.
        $confirmed = $this->book(['action' => 'confirm']);
        $this->actingAs($this->rep)->from("/orders/{$confirmed->id}")->delete("/orders/{$confirmed->id}")->assertSessionHasErrors('order');
        $this->actingAs($this->rep)->from("/orders/{$confirmed->id}")->put("/orders/{$confirmed->id}", $this->payload())->assertSessionHasErrors('order');
        $this->actingAs($this->rep)->get("/orders/{$confirmed->id}/edit")->assertOk()->assertViewIs('orders.edit-details');

        $doctor = Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($this->rep)->patch("/orders/{$confirmed->id}/details", [
            'lock_version' => $confirmed->fresh()->lock_version,
            'expected_dispatch_date' => today()->addDays(7)->toDateString(),
            'doctor_id' => $doctor->id,
            'remarks' => 'Deliver before noon',
        ])->assertSessionHasNoErrors()->assertRedirect("/orders/{$confirmed->id}");

        $confirmed->refresh();
        $this->assertSame($doctor->id, $confirmed->doctor_id);
        $this->assertSame('100.79', $confirmed->grand_total);
        $this->assertTrue($confirmed->events()->where('description', 'like', 'Updated%')->exists());
        $this->assertSame(1, Order::count());
    }

    public function test_quantities_can_be_cancelled_until_the_order_is_cancelled(): void
    {
        $order = $this->book(['action' => 'confirm'], [
            ['product_id' => $this->product->id, 'qty' => 10, 'free_qty' => 2, 'rate' => '30'],
        ]);
        $line = $order->lines()->first();
        $this->assertSame('336.00', $order->grand_total); // 300 + 12%

        $this->actingAs($this->rep)->get("/orders/{$order->id}/cancel")->assertOk();

        // A reason is required, and more than is pending cannot be cancelled.
        $this->actingAs($this->rep)->post("/orders/{$order->id}/cancel", [
            'mode' => 'lines', 'lock_version' => $order->lock_version, 'lines' => [$line->id => ['qty' => 4]],
        ])->assertSessionHasErrors('reason');
        $this->actingAs($this->rep)->post("/orders/{$order->id}/cancel", [
            'mode' => 'lines', 'reason' => 'Too many', 'lock_version' => $order->lock_version, 'lines' => [$line->id => ['qty' => 11]],
        ])->assertSessionHasErrors("lines.{$line->id}.qty");
        $this->actingAs($this->rep)->post("/orders/{$order->id}/cancel", [
            'mode' => 'lines', 'reason' => 'Nothing', 'lock_version' => $order->lock_version, 'lines' => [$line->id => ['qty' => 0]],
        ])->assertSessionHasErrors('lines');

        $this->actingAs($this->rep)->post("/orders/{$order->id}/cancel", [
            'mode' => 'lines', 'reason' => 'Customer reduced the order', 'lock_version' => $order->lock_version,
            'lines' => [$line->id => ['qty' => 4, 'free_qty' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect("/orders/{$order->id}");

        $order->refresh();
        $line->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertSame([6, 1], [$line->pendingQty(), $line->pendingFreeQty()]);
        $this->assertSame(['336.00', '134.40', '201.60'], [$order->grand_total, $order->cancelled_total, $order->net_total]);
        $this->assertSame('134.40', $line->cancellations()->first()->amount);

        // The old lock version is now stale.
        $this->actingAs($this->rep)->post("/orders/{$order->id}/cancel", [
            'mode' => 'all', 'reason' => 'Stale', 'lock_version' => $order->lock_version - 1,
        ])->assertSessionHasErrors('order');

        $this->actingAs($this->rep)->post("/orders/{$order->id}/cancel", [
            'mode' => 'all', 'reason' => 'Shop closed', 'lock_version' => $order->lock_version,
        ])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertNotNull($order->cancelled_at);
        $this->assertSame(['0.00', '336.00'], [$order->net_total, $order->cancelled_total]);
        $timeline = $order->events()->pluck('description')->all();
        $this->assertSame('Draft created', $timeline[0]);
        $this->assertStringStartsWith('Confirmed as '.$order->order_number, $timeline[1]);
        $this->assertSame('Status: Cancelled', end($timeline));
        $this->actingAs($this->rep)->get("/orders/{$order->id}")->assertOk()->assertSee('Shop closed')->assertSee('Customer reduced the order');

        // Nothing is left to cancel.
        $this->actingAs($this->rep)->get("/orders/{$order->id}/cancel")->assertRedirect("/orders/{$order->id}");
    }

    public function test_index_filters_and_summarises_orders(): void
    {
        $chemist = Customer::factory()->chemist()->create(['workspace_id' => $this->rep->workspace_id, 'firm_name' => 'Zed Chemist']);
        $a = $this->book(['action' => 'confirm']);
        $this->book(['customer_id' => $chemist->id]);

        $response = $this->actingAs($this->rep)->get('/orders')->assertOk();
        $this->assertSame('100.79', number_format((float) $response->viewData('bookedNet'), 2, '.', ''));
        $this->assertSame(1, $response->viewData('bookedCount'));
        $this->assertCount(2, $response->viewData('orders'));

        $this->actingAs($this->rep)->get('/orders?status=draft')->assertOk()->assertViewHas('orders', fn ($p) => $p->count() === 1);
        $this->actingAs($this->rep)->get('/orders?status=open')->assertOk()->assertViewHas('orders', fn ($p) => $p->first()->is($a));
        $this->actingAs($this->rep)->get("/orders?q={$a->order_number}")->assertOk()->assertViewHas('orders', fn ($p) => $p->count() === 1);
        $this->actingAs($this->rep)->get("/orders?customer_id={$chemist->id}")->assertOk()->assertViewHas('orders', fn ($p) => $p->count() === 1);

        // Order history on the customer profile and the dashboard.
        $this->actingAs($this->rep)->get("/customers/{$this->customer->id}")->assertOk()->assertSee($a->order_number)->assertSee('Book order');
        $this->actingAs($this->rep)->get('/dashboard')->assertOk()->assertSee('Orders booked')->assertSee('₹100.79');
    }

    public function test_order_is_prefilled_from_a_visit(): void
    {
        $doctor = Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id, 'preferred_stockist_id' => $this->customer->id]);
        $this->actingAs($this->rep)->post('/visits', [
            'contact' => "doctor:{$doctor->id}",
            'visited_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'purpose' => 'promotion', 'outcome' => 'interest',
            'products' => [['product_id' => $this->product->id, 'samples_qty' => 0, 'interest' => 'high', 'demand_qty' => 25]],
        ])->assertSessionHasNoErrors();
        $visit = Visit::firstOrFail();

        $this->actingAs($this->rep)->get("/visits/{$visit->id}")->assertOk()->assertSee("/orders/create?visit={$visit->id}", false);
        $response = $this->actingAs($this->rep)->get("/orders/create?visit={$visit->id}")->assertOk();
        $this->assertSame($this->customer->id, $response->viewData('order')->customer_id);
        $this->assertSame($doctor->id, $response->viewData('order')->doctor_id);
        $this->assertSame([['product_id' => $this->product->id, 'qty' => 25]], $response->viewData('lines'));

        $order = $this->book(['visit_id' => $visit->id, 'doctor_id' => $doctor->id]);
        $this->assertTrue($order->visit->is($visit));
        $this->actingAs($this->rep)->get("/doctors/{$doctor->id}")->assertOk()->assertSee($order->reference());
    }

    public function test_print_and_whatsapp_share(): void
    {
        $order = $this->book(['action' => 'confirm']);

        $this->actingAs($this->rep)->get("/orders/{$order->id}/print")->assertOk()
            ->assertSee($order->order_number)->assertSee('Paracet 500')->assertSee('₹100.79')->assertSee('not a tax invoice');

        $response = $this->actingAs($this->rep)->get("/orders/{$order->id}")->assertOk();
        $url = $response->viewData('whatsapp');
        $this->assertStringStartsWith('https://wa.me/919876543210?text=', $url);
        $this->assertStringContainsString('Paracet 500', rawurldecode($url));
        $this->assertStringContainsString('3 + 1 free', rawurldecode($url));
    }

    public function test_back_office_can_view_but_not_book_and_workspaces_are_isolated(): void
    {
        $order = $this->book(['action' => 'confirm']);
        $office = $this->backOffice(['workspace_id' => $this->rep->workspace_id]);

        $this->actingAs($office)->get('/orders')->assertOk()->assertDontSee('New order');
        $this->actingAs($office)->get("/orders/{$order->id}")->assertOk()->assertDontSee('Cancel quantities');
        $this->actingAs($office)->get('/orders/create')->assertForbidden();
        $this->actingAs($office)->post('/orders', $this->payload())->assertForbidden();
        $this->actingAs($office)->post("/orders/{$order->id}/cancel", ['mode' => 'all', 'reason' => 'x', 'lock_version' => 1])->assertForbidden();

        $stranger = $this->executive();
        $this->actingAs($stranger)->get("/orders/{$order->id}")->assertNotFound();
        $this->actingAs($stranger)->get("/orders/{$order->id}/print")->assertNotFound();
        $this->actingAs($stranger)->get('/orders')->assertOk()->assertViewHas('orders', fn ($p) => $p->isEmpty());
    }

    public function test_order_changes_are_audited(): void
    {
        $order = $this->book(['action' => 'confirm']);

        $this->actingAs($this->admin(['workspace_id' => $this->rep->workspace_id]))->get('/audit-logs')->assertOk()
            ->assertSee('order');
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'order', 'auditable_id' => $order->id, 'event' => 'created']);
    }
}
