<?php

namespace Tests\Feature\Fulfilment;

use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Orders\OrderService;
use Tests\TestCase;

abstract class FulfilmentTestCase extends TestCase
{
    protected User $rep;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rep = $this->executive();
        $this->customer = Customer::factory()->create(['workspace_id' => $this->rep->workspace_id, 'credit_days' => 30]);
    }

    protected function product(array $attributes = []): Product
    {
        return Product::factory()->create(array_merge([
            'workspace_id' => $this->rep->workspace_id, 'mrp' => '200', 'gst_rate' => '12',
        ], $attributes));
    }

    /**
     * A confirmed order. Each line: [Product, qty, rate, free_qty].
     *
     * @param  list<array{0: Product, 1: int, 2?: string, 3?: int}>  $lines
     */
    protected function confirmedOrder(array $lines): Order
    {
        $this->actingAs($this->rep);
        $service = app(OrderService::class);
        $order = $service->saveDraft($this->rep, [
            'customer_id' => $this->customer->id, 'order_date' => today()->subDays(5)->toDateString(),
            'doctor_id' => null, 'visit_id' => null, 'expected_dispatch_date' => null, 'remarks' => null,
        ], array_map(fn ($l) => ['product_id' => $l[0]->id, 'qty' => $l[1], 'rate' => $l[2] ?? '100', 'free_qty' => $l[3] ?? 0], $lines));

        return $service->confirm($order)->load('lines');
    }

    /** Posts a dispatch; $quantities maps product id => qty (or [qty, free]). */
    protected function dispatch(Order $order, array $quantities, array $header = [], ?User $as = null): Dispatch
    {
        $this->actingAs($as ?? $this->rep)->post("/orders/{$order->id}/dispatches", array_merge([
            'dispatch_date' => today()->toDateString(),
            'transporter' => 'Speed Cargo',
            'lines' => $this->linesByProduct($order, $quantities),
        ], $header))->assertSessionHasNoErrors();

        return Dispatch::latest('id')->firstOrFail();
    }

    protected function linesByProduct(Order $order, array $quantities): array
    {
        $lines = [];
        foreach ($order->lines()->get() as $line) {
            $q = (array) ($quantities[$line->product_id] ?? 0);
            $lines[$line->id] = ['qty' => $q[0] ?? 0, 'free_qty' => $q[1] ?? 0];
        }

        return $lines;
    }

    /** Posts an invoice against an order; $quantities maps product id => qty. */
    protected function invoice(Order $order, array $quantities, array $header = []): Invoice
    {
        $lines = [];
        foreach ($order->lines()->get() as $line) {
            if (isset($quantities[$line->product_id])) {
                $lines[] = ['order_line_id' => $line->id, 'product_id' => $line->product_id, 'qty' => $quantities[$line->product_id], 'rate' => $line->rate];
            }
        }

        $this->actingAs($this->rep)->post('/invoices', array_merge([
            'invoice_number' => 'INV-'.fake()->unique()->numberBetween(100, 999),
            'order_id' => $order->id,
            'invoice_date' => today()->toDateString(),
            'lines' => $lines,
        ], $header))->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }
}
