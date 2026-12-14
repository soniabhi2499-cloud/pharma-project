<?php

namespace Tests\Feature\Fulfilment;

use App\Enums\CreditNoteStatus;
use App\Enums\DocumentStatus;
use App\Enums\OrderStatus;
use App\Models\CreditNote;
use App\Models\SalesReturn;

class ReturnAndCreditNoteTest extends FulfilmentTestCase
{
    public function test_return_with_credit_note_adjusts_the_balance_only_once_confirmed(): void
    {
        $product = $this->product(['gst_rate' => '12']);
        $order = $this->confirmedOrder([[$product, 10, '100']]);
        $this->dispatch($order, [$product->id => 10]);
        $invoice = $this->invoice($order, [$product->id => 10]); // ₹1,120
        $invoiceLine = $invoice->lines()->first();

        $this->actingAs($this->rep)->get('/returns/create')->assertOk()->assertSee($invoice->invoice_number);
        $this->actingAs($this->rep)->get("/returns/create?invoice={$invoice->id}")->assertOk();

        // More than was billed is refused.
        $this->actingAs($this->rep)->post('/returns', [
            'invoice_id' => $invoice->id, 'return_date' => today()->toDateString(), 'reason' => 'damaged',
            'lines' => [$invoiceLine->id => ['qty' => 11]],
        ])->assertSessionHasErrors("lines.{$invoiceLine->id}.qty");

        $this->actingAs($this->rep)->post('/returns', [
            'invoice_id' => $invoice->id, 'return_date' => today()->toDateString(), 'reason' => 'damaged', 'replacement' => '0',
            'lines' => [$invoiceLine->id => ['qty' => 2]],
        ])->assertSessionHasNoErrors();
        $return = SalesReturn::firstOrFail();
        $this->assertSame('224.00', $return->value);
        $this->assertSame([2, 2], [$invoiceLine->fresh()->returned_qty, $order->lines()->first()->returned_qty]);
        // The return alone changes nothing owed, and does not reopen the order.
        $this->assertSame('1120.00', $invoice->fresh()->balance);
        $this->assertSame(OrderStatus::Dispatched, $order->fresh()->status);

        // Credit note: pending first.
        $this->actingAs($this->rep)->get("/credit-notes/create?return={$return->id}")->assertOk()->assertSee('224.00');
        $this->actingAs($this->rep)->post('/credit-notes', [
            'credit_note_number' => 'CN-1', 'invoice_id' => $invoice->id, 'sales_return_id' => $return->id,
            'credit_date' => today()->toDateString(), 'amount' => '224', 'reason' => 'Goods returned',
        ])->assertSessionHasNoErrors();
        $note = CreditNote::firstOrFail();
        $this->assertSame(CreditNoteStatus::Pending, $note->status);
        $this->assertSame('1120.00', $invoice->fresh()->balance);

        // Only an admin or back office confirms; executives cannot.
        $this->actingAs($this->rep)->post("/credit-notes/{$note->id}/confirm", ['lock_version' => $note->lock_version])->assertForbidden();
        $office = $this->backOffice(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($office)->post("/credit-notes/{$note->id}/confirm", ['lock_version' => $note->lock_version])->assertSessionHasNoErrors();

        $note->refresh();
        $invoice->refresh();
        $this->assertSame(CreditNoteStatus::Confirmed, $note->status);
        $this->assertSame($office->id, $note->confirmed_by);
        $this->assertSame(['224.00', '896.00'], [$invoice->credited_amount, $invoice->balance]);

        // Linked records cannot be cancelled out of order.
        $this->actingAs($this->rep)->from("/returns/{$return->id}")->post("/returns/{$return->id}/cancel", ['reason' => 'Oops'])->assertSessionHasErrors('return');
        $this->actingAs($this->rep)->from("/invoices/{$invoice->id}")->post("/invoices/{$invoice->id}/cancel", ['reason' => 'Oops', 'lock_version' => $invoice->lock_version])->assertSessionHasErrors('invoice');

        // Cancelling the confirmed credit note restores the balance; the record is kept.
        $this->actingAs($this->rep)->post("/credit-notes/{$note->id}/cancel", ['reason' => 'Company withdrew it', 'lock_version' => $note->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(['0.00', '1120.00'], [$invoice->fresh()->credited_amount, $invoice->fresh()->balance]);
        $this->assertSame(CreditNoteStatus::Cancelled, $note->fresh()->status);

        $this->actingAs($this->rep)->post("/returns/{$return->id}/cancel", ['reason' => 'Logged twice'])->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::Cancelled, $return->fresh()->status);
        $this->assertSame([0, 0], [$invoiceLine->fresh()->returned_qty, $order->lines()->first()->returned_qty]);

        foreach (['/returns', "/returns/{$return->id}", '/credit-notes', "/credit-notes/{$note->id}", "/invoices/{$invoice->id}"] as $page) {
            $this->actingAs($this->rep)->get($page)->assertOk();
        }
    }

    public function test_credit_cannot_exceed_the_invoice_balance(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 1, '100']]);
        $invoice = $this->invoice($order, [$product->id => 1]); // ₹112

        $post = fn (array $data) => $this->actingAs($this->rep)->post('/credit-notes', array_merge([
            'credit_note_number' => 'CN-9', 'invoice_id' => $invoice->id, 'credit_date' => today()->toDateString(), 'amount' => '100', 'reason' => 'Rate difference',
        ], $data));

        $post(['amount' => '112.01'])->assertSessionHasErrors('amount');
        $post(['amount' => '0'])->assertSessionHasErrors('amount');
        $post(['credit_date' => today()->subYear()->toDateString()])->assertSessionHasErrors('credit_date');

        $post([])->assertSessionHasNoErrors();
        $post(['credit_note_number' => 'cn-9'])->assertSessionHasErrors('credit_note_number');
        $post(['credit_note_number' => 'CN-10', 'amount' => '50'])->assertSessionHasNoErrors();

        // Both are within the balance on their own, but not together: the second confirmation is refused.
        $admin = $this->admin(['workspace_id' => $this->rep->workspace_id]);
        [$first, $second] = CreditNote::orderBy('id')->get()->all();
        $this->actingAs($admin)->post("/credit-notes/{$first->id}/confirm", ['lock_version' => $first->lock_version])->assertSessionHasNoErrors();
        $this->actingAs($admin)->from("/credit-notes/{$second->id}")->post("/credit-notes/{$second->id}/confirm", ['lock_version' => $second->lock_version])
            ->assertSessionHasErrors('credit_note');
        $this->assertSame('12.00', $invoice->fresh()->balance);
    }

    public function test_replacement_return_reopens_the_order(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 10]]);
        $dispatch = $this->dispatch($order, [$product->id => 10]);
        $this->actingAs($this->rep)->patch("/dispatches/{$dispatch->id}/deliver", ['delivered_on' => today()->toDateString(), 'lock_version' => $dispatch->lock_version]);
        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $line = $order->lines()->first();

        // Against the order (not invoiced), with replacement agreed.
        $this->actingAs($this->rep)->get("/returns/create?order={$order->id}")->assertOk();
        $this->actingAs($this->rep)->post('/returns', [
            'order_id' => $order->id, 'return_date' => today()->toDateString(), 'reason' => 'expired', 'replacement' => '1',
            'lines' => [$line->id => ['qty' => 3]],
        ])->assertSessionHasNoErrors();
        $return = SalesReturn::firstOrFail();

        $line->refresh();
        $this->assertSame([3, 3, 3], [$line->returned_qty, $line->replacement_qty, $line->pendingQty()]);
        $this->assertSame(OrderStatus::PartiallyDispatched, $order->fresh()->status);

        // The replacement is dispatched like any pending quantity…
        $replacement = $this->dispatch($order, [$product->id => 3]);
        $this->assertSame(0, $line->fresh()->pendingQty());
        $this->assertSame(OrderStatus::Dispatched, $order->fresh()->status);

        // …after which the return can no longer be cancelled.
        $this->actingAs($this->rep)->from("/returns/{$return->id}")->post("/returns/{$return->id}/cancel", ['reason' => 'Wrong'])->assertSessionHasErrors('return');

        // Goods not dispatched cannot be returned: 10 + 3 dispatched, 3 returned → at most 10 more.
        $this->actingAs($this->rep)->post('/returns', [
            'order_id' => $order->id, 'return_date' => today()->toDateString(), 'reason' => 'excess',
            'lines' => [$line->id => ['qty' => 11]],
        ])->assertSessionHasErrors("lines.{$line->id}.qty");

        $this->actingAs($this->rep)->get("/orders/{$order->id}")->assertOk()->assertSee($return->return_number)->assertSee($replacement->dispatch_number);
    }

    public function test_returns_need_a_dispatched_source(): void
    {
        $product = $this->product();
        $order = $this->confirmedOrder([[$product, 10]]);
        $line = $order->lines()->first();

        // Invoiced but never dispatched: nothing can come back.
        $invoice = $this->invoice($order, [$product->id => 10]);
        $this->actingAs($this->rep)->post('/returns', [
            'invoice_id' => $invoice->id, 'return_date' => today()->toDateString(), 'reason' => 'damaged',
            'lines' => [$invoice->lines()->first()->id => ['qty' => 1]],
        ])->assertSessionHasErrors();

        $this->actingAs($this->rep)->post('/returns', [
            'return_date' => today()->toDateString(), 'reason' => 'damaged', 'lines' => [$line->id => ['qty' => 1]],
        ])->assertSessionHasErrors('order_id');

        $this->assertSame(0, SalesReturn::count());
    }
}
