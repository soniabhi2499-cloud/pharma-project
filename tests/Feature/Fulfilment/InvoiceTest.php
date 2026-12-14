<?php

namespace Tests\Feature\Fulfilment;

use App\Enums\DocumentStatus;
use App\Enums\PaymentState;
use App\Models\Invoice;

class InvoiceTest extends FulfilmentTestCase
{
    public function test_invoice_against_an_order_with_partial_billing(): void
    {
        [$a, $b] = [$this->product(['gst_rate' => '12']), $this->product(['gst_rate' => '5'])];
        $order = $this->confirmedOrder([[$a, 10, '100'], [$b, 20, '50', 2]]);
        $dispatch = $this->dispatch($order, [$a->id => 10, $b->id => [20, 2]]);

        // The form is prefilled with everything unbilled at the booked price.
        $response = $this->actingAs($this->rep)->get("/invoices/create?order={$order->id}")->assertOk();
        $this->assertCount(2, $response->viewData('rows'));
        $this->assertSame([10, '100.00'], [$response->viewData('rows')[0]['qty'], $response->viewData('rows')[0]['rate']]);

        // Bill part of the order; free goods can be billed at zero.
        $invoice = $this->invoice($order, [$a->id => 6], [
            'invoice_number' => ' inv/24  ', 'round_off' => '-0.40', 'dispatch_id' => $dispatch->id,
        ]);

        $this->assertSame('INV/24', $invoice->invoice_number);
        $this->assertSame(['600.00', '72.00', '-0.40', '671.60', '671.60'], [
            $invoice->taxable_total, $invoice->tax_total, $invoice->round_off, $invoice->total, $invoice->balance,
        ]);
        // Due date from the customer's credit period.
        $this->assertSame(30, $invoice->credit_days);
        $this->assertSame(today()->addDays(30)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame(PaymentState::NotDue, $invoice->paymentState());

        $lineA = $order->lines()->where('product_id', $a->id)->first();
        $this->assertSame([6, 4], [$lineA->billed_qty, $lineA->unbilledQty()]);

        // Over-billing is refused; a second invoice bills the rest.
        $this->actingAs($this->rep)->post('/invoices', [
            'invoice_number' => 'INV/25', 'order_id' => $order->id, 'invoice_date' => today()->toDateString(),
            'lines' => [['order_line_id' => $lineA->id, 'product_id' => $a->id, 'qty' => 5, 'rate' => '100']],
        ])->assertSessionHasErrors('lines.0.qty');

        $second = $this->invoice($order, [$a->id => 4, $b->id => 20], ['invoice_number' => 'INV/25', 'credit_days' => 0]);
        $this->assertSame(today()->toDateString(), $second->due_date->toDateString());
        $this->assertSame(10, $lineA->fresh()->billed_qty);
        // b's 2 free goods are still unbilled, so the form offers just that line.
        $this->assertSame(2, $order->lines()->where('product_id', $b->id)->first()->unbilledFreeQty());
        $rows = $this->actingAs($this->rep)->get("/invoices/create?order={$order->id}")->assertOk()->viewData('rows');
        $this->assertSame([[$b->id, 0, 2]], array_map(fn ($r) => [$r['product_id'], $r['qty'], $r['free_qty']], $rows));

        $this->actingAs($this->rep)->get("/invoices/{$invoice->id}")->assertOk()->assertSee('INV/24')->assertSee('₹671.60');
        $this->actingAs($this->rep)->get("/orders/{$order->id}")->assertOk()->assertSee('INV/25');
    }

    public function test_duplicate_invoice_numbers_are_refused_until_cancelled(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 10]]);
        $invoice = $this->invoice($order, [$product->id => 5], ['invoice_number' => 'GST/101']);

        $this->actingAs($this->rep)->post('/invoices', [
            'invoice_number' => 'gst/101', 'customer_id' => $this->customer->id, 'invoice_date' => today()->toDateString(),
            'lines' => [['product_id' => $product->id, 'qty' => 1, 'rate' => '10']],
        ])->assertSessionHasErrors('invoice_number');

        // Cancelling puts the billed quantity back and frees the number.
        $this->actingAs($this->rep)->post("/invoices/{$invoice->id}/cancel", ['reason' => 'Wrong customer', 'lock_version' => $invoice->lock_version])
            ->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(DocumentStatus::Cancelled, $invoice->status);
        $this->assertSame('0.00', $invoice->balance);
        $this->assertSame(0, $order->lines()->first()->billed_qty);

        $again = $this->invoice($order, [$product->id => 10], ['invoice_number' => 'GST/101']);
        $this->assertSame(2, Invoice::count());
        $this->assertTrue($again->isActive());
    }

    public function test_direct_invoice_without_an_order(): void
    {
        $product = $this->product(['gst_rate' => '18']);

        $this->actingAs($this->rep)->get("/invoices/create?customer={$this->customer->id}")->assertOk();
        $this->actingAs($this->rep)->post('/invoices', [
            'invoice_number' => 'D-1', 'customer_id' => $this->customer->id, 'invoice_date' => today()->subDays(40)->toDateString(),
            'credit_days' => 15, 'lines' => [['product_id' => $product->id, 'qty' => 3, 'rate' => '33.33', 'discount_percent' => '10']],
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertNull($invoice->order_id);
        $this->assertSame('106.19', $invoice->total); // 89.99 taxable + 16.20 GST (18% of 89.99 = 16.198, rounded half-up)
        $this->assertSame(PaymentState::Overdue, $invoice->paymentState());
        $this->assertSame(25, $invoice->overdueDays());

        $this->actingAs($this->rep)->get('/invoices?status=overdue')->assertOk()->assertViewHas('invoices', fn ($p) => $p->count() === 1)
            ->assertViewHas('summary', fn ($s) => $s['overdue'] === '106.19' || (float) $s['overdue'] === 106.19);
        $this->actingAs($this->rep)->get("/customers/{$this->customer->id}")->assertOk()->assertSee('D-1')->assertSee('Overdue');
        $this->actingAs($this->rep)->get('/dashboard')->assertOk()->assertSee('₹106.19');
    }

    public function test_invoice_validation(): void
    {
        $product = $this->product();
        $other = $this->product();
        $order = $this->confirmedOrder([[$product, 10]]);
        $line = $order->lines()->first();
        $post = fn (array $data) => $this->actingAs($this->rep)->post('/invoices', array_merge([
            'invoice_number' => 'V-1', 'order_id' => $order->id, 'invoice_date' => today()->toDateString(),
            'lines' => [['order_line_id' => $line->id, 'product_id' => $product->id, 'qty' => 1, 'rate' => '100']],
        ], $data));

        $post(['invoice_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('invoice_date');
        $post(['round_off' => '25'])->assertSessionHasErrors('round_off');
        $post(['invoice_number' => ''])->assertSessionHasErrors('invoice_number');
        $post(['lines' => [['order_line_id' => $line->id, 'product_id' => $other->id, 'qty' => 1, 'rate' => '1']]])->assertSessionHasErrors('lines.0.product_id');
        $post(['lines' => [['product_id' => $product->id, 'qty' => 0, 'rate' => '1']]])->assertSessionHasErrors('lines.0.qty');
        $post(['order_id' => null, 'customer_id' => null, 'lines' => [['product_id' => $product->id, 'qty' => 1, 'rate' => '1']]])->assertSessionHasErrors('customer_id');
        $this->assertSame(0, Invoice::count());
    }

    public function test_invoice_details_can_be_corrected(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 10]]);
        $invoice = $this->invoice($order, [$product->id => 10], ['invoice_number' => 'A-1']);

        $this->actingAs($this->rep)->get("/invoices/{$invoice->id}/edit")->assertOk();
        $this->actingAs($this->rep)->put("/invoices/{$invoice->id}", [
            'invoice_number' => 'A-2', 'invoice_date' => today()->subDays(10)->toDateString(), 'credit_days' => 7,
            'lock_version' => $invoice->lock_version,
        ])->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('A-2', $invoice->invoice_number);
        $this->assertSame(today()->subDays(3)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame(PaymentState::Overdue, $invoice->paymentState());

        $this->actingAs($this->rep)->from("/invoices/{$invoice->id}/edit")->put("/invoices/{$invoice->id}", [
            'invoice_number' => 'A-3', 'invoice_date' => today()->toDateString(), 'credit_days' => 7, 'lock_version' => $invoice->lock_version - 1,
        ])->assertSessionHasErrors('invoice');
    }

    public function test_back_office_records_invoices_and_other_workspaces_cannot_see_them(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 10]]);
        $invoice = $this->invoice($order, [$product->id => 10]);

        $office = $this->backOffice(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($office)->get("/invoices/{$invoice->id}")->assertOk()->assertSee('Cancel invoice');
        $this->actingAs($this->executive())->get("/invoices/{$invoice->id}")->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'invoice', 'auditable_id' => $invoice->id, 'event' => 'created']);
    }
}
