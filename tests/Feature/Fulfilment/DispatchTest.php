<?php

namespace Tests\Feature\Fulfilment;

use App\Enums\DispatchStatus;
use App\Enums\OrderStatus;
use App\Models\Dispatch;

class DispatchTest extends FulfilmentTestCase
{
    /** Spec acceptance test: order 100; dispatch 60 then 40 → pending 40 then 0; full status after the second. */
    public function test_partial_then_full_dispatch_and_delivery(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 100, '100']]); // ₹11,200 incl. 12% GST

        $this->actingAs($this->rep)->get("/orders/{$order->id}/dispatches/create")->assertOk()->assertSee('Record dispatch');

        $first = $this->dispatch($order, [$product->id => 60], ['reference' => 'LR-1', 'expected_delivery_date' => today()->addDays(2)->toDateString()]);
        $line = $order->lines()->first();
        $this->assertSame(40, $line->pendingQty());
        $this->assertSame(OrderStatus::PartiallyDispatched, $order->fresh()->status);
        $this->assertSame('6720.00', $first->value);
        $this->assertSame(DispatchStatus::InTransit, $first->status);
        $this->assertSame('DS/'.\App\Support\DocumentNumber::financialYear(today()).'/0001', $first->dispatch_number);

        $second = $this->dispatch($order, [$product->id => 40]);
        $this->assertSame(0, $line->fresh()->pendingQty());
        $this->assertSame(OrderStatus::Dispatched, $order->fresh()->status);

        // Delivery is confirmed per dispatch; the order is delivered once both have arrived.
        $this->actingAs($this->rep)->patch("/dispatches/{$first->id}/deliver", ['delivered_on' => today()->toDateString(), 'lock_version' => $first->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Dispatched, $order->fresh()->status);
        $this->actingAs($this->rep)->patch("/dispatches/{$second->id}/deliver", ['delivered_on' => today()->toDateString(), 'lock_version' => $second->lock_version])
            ->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertNotNull($order->delivered_at);

        // Delivering twice is refused.
        $this->actingAs($this->rep)->from("/dispatches/{$first->id}")->patch("/dispatches/{$first->id}/deliver", ['delivered_on' => today()->toDateString(), 'lock_version' => $first->fresh()->lock_version])
            ->assertSessionHasErrors('dispatch');

        $this->actingAs($this->rep)->get("/orders/{$order->id}")->assertOk()->assertSee($first->dispatch_number)->assertSee($second->dispatch_number);
        $this->actingAs($this->rep)->get("/dispatches/{$first->id}")->assertOk()->assertSee('LR-1');
        $this->actingAs($this->rep)->get('/dispatches')->assertOk()->assertSee($second->dispatch_number);
    }

    /** The spec's example table: A 100/80, B 200/200, C 50/30 → pending 20, 0, 20; total 40. */
    public function test_pending_quantity_per_line_matches_the_spec_example(): void
    {
        [$a, $b, $c] = [$this->product(), $this->product(), $this->product()];
        $order = $this->confirmedOrder([[$a, 100], [$b, 200], [$c, 50]]);

        $this->dispatch($order, [$a->id => 80, $b->id => 200, $c->id => 30]);

        $pending = $order->lines()->get()->mapWithKeys(fn ($l) => [$l->product_id => $l->pendingQty()]);
        $this->assertSame([$a->id => 20, $b->id => 0, $c->id => 20], $pending->all());
        $this->assertSame(40, $pending->sum());
        $this->assertSame(OrderStatus::PartiallyDispatched, $order->fresh()->status);
    }

    public function test_dispatch_cannot_exceed_remaining_quantity(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 10, '100', 2]]);
        $line = $order->lines()->first();
        $post = fn (array $lines, array $header = []) => $this->actingAs($this->rep)
            ->post("/orders/{$order->id}/dispatches", array_merge(['dispatch_date' => today()->toDateString(), 'lines' => $lines], $header));

        $post([$line->id => ['qty' => 11]])->assertSessionHasErrors("lines.{$line->id}.qty");
        $post([$line->id => ['qty' => 1, 'free_qty' => 3]])->assertSessionHasErrors("lines.{$line->id}.free_qty");
        $post([$line->id => ['qty' => 0]])->assertSessionHasErrors('lines');
        $post([$line->id => ['qty' => 1]], ['dispatch_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('dispatch_date');
        $post([$line->id => ['qty' => 1]], ['dispatch_date' => today()->subDays(6)->toDateString()])->assertSessionHasErrors('dispatch_date');
        $this->assertSame(0, Dispatch::count());

        // After cancelling 4, only 6 can go; cancelling the rest after a part-dispatch closes the order as dispatched.
        $this->actingAs($this->rep)->post("/orders/{$order->id}/cancel", ['mode' => 'lines', 'reason' => 'Reduced', 'lock_version' => $order->fresh()->lock_version, 'lines' => [$line->id => ['qty' => 4]]]);
        $post([$line->id => ['qty' => 7]])->assertSessionHasErrors("lines.{$line->id}.qty");
        $this->dispatch($order, [$product->id => [5, 2]]);
        $this->actingAs($this->rep)->post("/orders/{$order->id}/cancel", ['mode' => 'all', 'reason' => 'Short supply', 'lock_version' => $order->fresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Dispatched, $order->fresh()->status);

        // Nothing is left, so no more dispatches.
        $this->actingAs($this->rep)->get("/orders/{$order->id}/dispatches/create")->assertRedirect("/orders/{$order->id}");
        $post([$line->id => ['qty' => 1]])->assertSessionHasErrors('order');
    }

    public function test_draft_orders_cannot_be_dispatched(): void
    {
        $product = $this->product();
        $this->actingAs($this->rep)->post('/orders', [
            'customer_id' => $this->customer->id, 'order_date' => today()->toDateString(),
            'lines' => [['product_id' => $product->id, 'qty' => 5, 'rate' => '10']], 'action' => 'draft',
        ]);
        $order = \App\Models\Order::firstOrFail();
        $line = $order->lines()->first();

        $this->actingAs($this->rep)->post("/orders/{$order->id}/dispatches", ['dispatch_date' => today()->toDateString(), 'lines' => [$line->id => ['qty' => 1]]])
            ->assertSessionHasErrors('order');
    }

    public function test_reversing_a_dispatch_reopens_the_quantity(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 10]]);
        $dispatch = $this->dispatch($order, [$product->id => 10]);
        $this->assertSame(OrderStatus::Dispatched, $order->fresh()->status);

        // A linked invoice blocks the reversal.
        $invoice = $this->invoice($order, [$product->id => 10], ['dispatch_id' => $dispatch->id]);
        $this->actingAs($this->rep)->from("/dispatches/{$dispatch->id}")->post("/dispatches/{$dispatch->id}/reverse", ['reason' => 'Wrong order', 'lock_version' => $dispatch->lock_version])
            ->assertSessionHasErrors('dispatch');
        $this->actingAs($this->rep)->post("/invoices/{$invoice->id}/cancel", ['reason' => 'Entered twice', 'lock_version' => $invoice->lock_version])->assertSessionHasNoErrors();

        $this->actingAs($this->rep)->post("/dispatches/{$dispatch->id}/reverse", ['reason' => 'Wrong order', 'lock_version' => $dispatch->lock_version])
            ->assertSessionHasNoErrors();

        $dispatch->refresh();
        $this->assertSame(DispatchStatus::Reversed, $dispatch->status);
        $this->assertSame('Wrong order', $dispatch->reversal_reason);
        $this->assertSame(10, $order->lines()->first()->pendingQty());
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
        $this->assertTrue($order->events()->where('event', 'dispatch_reversed')->exists());

        // Reversed dispatches drop out of the dispatched value, and a stale form is refused.
        $this->actingAs($this->rep)->get('/dispatches')->assertViewHas('totalValue', '0');
        $this->actingAs($this->rep)->from("/dispatches/{$dispatch->id}")->post("/dispatches/{$dispatch->id}/reverse", ['reason' => 'Again', 'lock_version' => $dispatch->lock_version])
            ->assertSessionHasErrors('dispatch');
    }

    public function test_dispatch_permissions_and_isolation(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 10]]);

        // Back office records dispatches (and cannot book orders).
        $office = $this->backOffice(['workspace_id' => $this->rep->workspace_id]);
        $dispatch = $this->dispatch($order, [$product->id => 4], [], $office);
        $this->assertSame($office->id, $dispatch->user_id);

        $stranger = $this->executive();
        $this->actingAs($stranger)->get("/dispatches/{$dispatch->id}")->assertNotFound();
        $this->actingAs($stranger)->get("/orders/{$order->id}/dispatches/create")->assertNotFound();
        $this->actingAs($stranger)->get('/dispatches')->assertOk()->assertViewHas('dispatches', fn ($p) => $p->isEmpty());
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'dispatch', 'auditable_id' => $dispatch->id, 'event' => 'created']);
    }
}
