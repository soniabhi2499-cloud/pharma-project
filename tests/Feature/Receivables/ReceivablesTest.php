<?php

namespace Tests\Feature\Receivables;

use App\Enums\PaymentState;
use App\Enums\ReceiptStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Fulfilment\InvoiceService;
use App\Services\Receivables\Ageing;
use App\Services\Receivables\CustomerLedger;
use Tests\TestCase;

class ReceivablesTest extends TestCase
{
    private User $rep;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rep = $this->executive();
        $this->customer = Customer::factory()->create(['workspace_id' => $this->rep->workspace_id, 'credit_days' => 30, 'code' => 'CU-0001']);
    }

    /** An invoice of $amount dated $daysAgo days back, due $creditDays after. */
    private function bill(string $amount, int $daysAgo = 0, int $creditDays = 30, ?Customer $customer = null, ?string $number = null): Invoice
    {
        $this->actingAs($this->rep);

        return app(InvoiceService::class)->createOpening($this->rep, [
            'customer_id' => ($customer ?? $this->customer)->id,
            'invoice_number' => $number ?? 'B-'.fake()->unique()->numberBetween(1000, 9999),
            'invoice_date' => today()->subDays($daysAgo)->toDateString(),
            'credit_days' => $creditDays,
            'amount' => $amount,
        ]);
    }

    private function receive(string $amount, array $allocations = [], array $extra = []): Receipt
    {
        $this->actingAs($this->rep)->post('/receipts', array_merge([
            'customer_id' => $this->customer->id, 'receipt_date' => today()->toDateString(),
            'amount' => $amount, 'mode' => 'cash', 'allocations' => $allocations,
            'idempotency_key' => fake()->uuid(),
        ], $extra))->assertSessionHasNoErrors();

        return Receipt::latest('id')->firstOrFail();
    }

    /** Spec acceptance test: invoice 10,000; receipt 4,000 → outstanding 6,000 with the right due/overdue status. */
    public function test_partial_payment_leaves_the_right_outstanding(): void
    {
        $notDue = $this->bill('10000', daysAgo: 10);
        $receipt = $this->receive('4000', [$notDue->id => '4000']);

        $notDue->refresh();
        $this->assertSame(['4000.00', '6000.00'], [$notDue->paid_amount, $notDue->balance]);
        $this->assertSame(PaymentState::NotDue, $notDue->paymentState());
        $this->assertSame(['4000.00', '0.00'], [$receipt->allocated_amount, $receipt->unallocated_amount]);
        $this->assertSame('RC/'.\App\Support\DocumentNumber::financialYear(today()).'/0001', $receipt->receipt_number);

        // The same position, past its due date, is overdue.
        $overdue = $this->bill('10000', daysAgo: 45);
        $this->receive('4000', [$overdue->id => '4000']);
        $this->assertSame(PaymentState::Overdue, $overdue->fresh()->paymentState());
        $this->assertSame(15, $overdue->fresh()->overdueDays());

        $summary = app(Ageing::class)->summary(today());
        $this->assertSame(['12000.00', '6000.00', '6000.00', '6000.00'], [
            $summary['totals']['outstanding'], $summary['totals']['not_due'], $summary['totals']['1_30'], $summary['totals']['overdue'],
        ]);
    }

    /** Spec acceptance test: one payment against two invoices, recorded once even if the form is sent twice. */
    public function test_one_payment_against_two_invoices_without_duplicates(): void
    {
        $first = $this->bill('3000', daysAgo: 40);
        $second = $this->bill('5000', daysAgo: 5);

        $this->actingAs($this->rep)->get("/receipts/create?customer={$this->customer->id}")->assertOk()
            ->assertSee($first->invoice_number)->assertSee($second->invoice_number);

        $payload = [
            'customer_id' => $this->customer->id, 'receipt_date' => today()->toDateString(), 'amount' => '7000', 'mode' => 'upi',
            'reference' => 'UPI-778', 'allocations' => [$first->id => '3000', $second->id => '4000'], 'idempotency_key' => 'form-key-1',
        ];
        $this->actingAs($this->rep)->post('/receipts', $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($this->rep)->post('/receipts', $payload)->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertSame(1, Receipt::count());
        $this->assertSame(2, Receipt::first()->allocations()->count());
        $this->assertSame(['0.00', '1000.00'], [$first->fresh()->balance, $second->fresh()->balance]);
        $this->assertSame(PaymentState::Settled, $first->fresh()->paymentState());

        // A new form with the same UPI reference is refused as a duplicate.
        $this->actingAs($this->rep)->post('/receipts', array_merge($payload, ['idempotency_key' => 'form-key-2', 'allocations' => []]))
            ->assertSessionHasErrors('reference');
        $this->assertSame(1, Receipt::count());
    }

    public function test_allocations_are_validated(): void
    {
        $invoice = $this->bill('1000');
        $other = Customer::factory()->create(['workspace_id' => $this->rep->workspace_id]);
        $foreign = $this->bill('500', customer: $other);
        $post = fn (array $data) => $this->actingAs($this->rep)->post('/receipts', array_merge([
            'customer_id' => $this->customer->id, 'receipt_date' => today()->toDateString(), 'amount' => '800', 'mode' => 'cash',
        ], $data));

        $post(['allocations' => [$invoice->id => '900']])->assertSessionHasErrors('allocations');           // more than the receipt
        $post(['amount' => '5000', 'allocations' => [$invoice->id => '1000.01']])->assertSessionHasErrors("allocations.{$invoice->id}"); // more than the balance
        $post(['allocations' => [$foreign->id => '100']])->assertSessionHasErrors("allocations.{$foreign->id}"); // another customer's
        $post(['amount' => '0'])->assertSessionHasErrors('amount');
        $post(['mode' => 'cheque'])->assertSessionHasErrors('reference');
        $post(['receipt_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('receipt_date');
        $this->assertSame(0, Receipt::count());
        $this->assertSame('1000.00', $invoice->fresh()->balance);
    }

    public function test_advance_is_kept_and_applied_later(): void
    {
        $receipt = $this->receive('2500'); // no invoices yet
        $this->assertSame('2500.00', $receipt->unallocated_amount);
        $this->assertSame(['outstanding' => '0.00', 'advance' => '2500.00', 'net' => '-2500.00'], app(CustomerLedger::class)->position($this->customer));

        $invoice = $this->bill('2000', number: 'LATE-1');
        $this->actingAs($this->rep)->get("/receipts/{$receipt->id}")->assertOk()->assertSee('Apply the advance')->assertSee('LATE-1');

        $this->actingAs($this->rep)->post("/receipts/{$receipt->id}/allocate", ['allocations' => [$invoice->id => '2600'], 'lock_version' => $receipt->lock_version])
            ->assertSessionHasErrors('allocations');
        $this->actingAs($this->rep)->post("/receipts/{$receipt->id}/allocate", ['allocations' => [$invoice->id => '2000'], 'lock_version' => $receipt->lock_version])
            ->assertSessionHasNoErrors();

        $receipt->refresh();
        $this->assertSame(['2000.00', '500.00'], [$receipt->allocated_amount, $receipt->unallocated_amount]);
        $this->assertSame('0.00', $invoice->fresh()->balance);
        $this->assertSame(today()->toDateString(), $receipt->allocations()->first()->allocated_on->toDateString());
        $this->assertSame(['outstanding' => '0.00', 'advance' => '500.00', 'net' => '-500.00'], app(CustomerLedger::class)->position($this->customer));
    }

    /** Spec acceptance test: reversing a transaction corrects the totals and keeps the audit trail. */
    public function test_reversing_a_receipt_reopens_the_invoices(): void
    {
        $invoice = $this->bill('10000');
        $receipt = $this->receive('4000', [$invoice->id => '4000'], ['mode' => 'cheque', 'reference' => '000123']);

        // A paid invoice cannot be cancelled.
        $this->actingAs($this->rep)->from("/invoices/{$invoice->id}")->post("/invoices/{$invoice->id}/cancel", ['reason' => 'x x', 'lock_version' => $invoice->fresh()->lock_version])
            ->assertSessionHasErrors('invoice');

        $this->actingAs($this->rep)->post("/receipts/{$receipt->id}/reverse", ['reason' => 'Cheque bounced', 'lock_version' => $receipt->lock_version])
            ->assertSessionHasNoErrors();

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::Reversed, $receipt->status);
        $this->assertSame(['0.00', '10000.00'], [$invoice->fresh()->paid_amount, $invoice->fresh()->balance]);
        $this->assertSame(1, $receipt->allocations()->count(), 'Allocations stay on record.');
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'receipt', 'auditable_id' => $receipt->id, 'event' => 'updated']);

        // Reversed receipts drop out of the collected total, and the same cheque can be entered again.
        $this->actingAs($this->rep)->get('/receipts')->assertViewHas('collected', '0');
        $this->receive('4000', [$invoice->id => '4000'], ['mode' => 'cheque', 'reference' => '000123']);
        $this->assertSame('6000.00', $invoice->fresh()->balance);

        $this->actingAs($this->rep)->from("/receipts/{$receipt->id}")->post("/receipts/{$receipt->id}/reverse", ['reason' => 'again', 'lock_version' => $receipt->lock_version])
            ->assertSessionHasErrors('receipt');
    }

    public function test_ledger_runs_and_reconciles_with_invoice_balances(): void
    {
        $old = $this->bill('5000', daysAgo: 60, number: 'OLD-1');
        $new = $this->bill('3000', daysAgo: 10, number: 'NEW-1');
        $paid = $this->receive('6000', [$old->id => '5000', $new->id => '500'], ['receipt_date' => today()->subDays(5)->toDateString()]);
        $bounced = $this->receive('1000', [$new->id => '1000']);
        $this->actingAs($this->rep)->post("/receipts/{$bounced->id}/reverse", ['reason' => 'Bounced', 'lock_version' => $bounced->lock_version]);

        // Whole history: 8000 billed − 6000 received (+1000 −1000 reversed) = 2000; split as 2500 unpaid − 500 advance.
        $ledger = app(CustomerLedger::class)->build($this->customer, today()->subYear(), today());
        $this->assertSame(['0.00', '9000.00', '7000.00', '2000.00'], [$ledger['opening'], $ledger['debits'], $ledger['credits'], $ledger['closing']]);
        $this->assertSame(['Opening due', 'Opening due', 'Receipt', 'Receipt', 'Receipt reversed'], array_column($ledger['entries'], 'type'));
        $position = app(CustomerLedger::class)->position($this->customer);
        $this->assertSame(['2500.00', '500.00', '2000.00'], [$position['outstanding'], $position['advance'], $position['net']]);
        $this->assertSame($ledger['closing'], $position['net']);

        // From a later date, earlier entries roll into the opening balance.
        $later = app(CustomerLedger::class)->build($this->customer, today()->subDays(7), today());
        $this->assertSame('8000.00', $later['opening']);
        $this->assertSame('2000.00', $later['closing']);

        $this->actingAs($this->rep)->get("/customers/{$this->customer->id}/ledger")->assertOk()->assertSee('OLD-1')->assertSee('Receipt reversed');
        $this->actingAs($this->rep)->get("/customers/{$this->customer->id}/ledger/export")->assertOk()->assertDownload();
    }

    public function test_ageing_bands_and_as_of_dates(): void
    {
        $this->bill('100', daysAgo: 10, creditDays: 30);   // not due
        $this->bill('200', daysAgo: 45, creditDays: 30);   // 15 days overdue
        $this->bill('300', daysAgo: 80, creditDays: 30);   // 50
        $this->bill('400', daysAgo: 110, creditDays: 30);  // 80
        $oldest = $this->bill('500', daysAgo: 200, creditDays: 30); // 170

        $summary = app(Ageing::class)->summary(today());
        $this->assertSame(['100.00', '200.00', '300.00', '400.00', '500.00', '1500.00', '1400.00'], [
            $summary['totals']['not_due'], $summary['totals']['1_30'], $summary['totals']['31_60'], $summary['totals']['61_90'],
            $summary['totals']['90_plus'], $summary['totals']['outstanding'], $summary['totals']['overdue'],
        ]);

        // Paid 10 days ago, reversed today: before today it counted as paid; today it does not.
        $receipt = $this->receive('500', [$oldest->id => '500'], ['receipt_date' => today()->subDays(10)->toDateString()]);
        $this->assertSame('1000.00', app(Ageing::class)->summary(today())['totals']['outstanding']);
        $this->actingAs($this->rep)->post("/receipts/{$receipt->id}/reverse", ['reason' => 'Bounced', 'lock_version' => $receipt->lock_version]);
        $this->assertSame('1500.00', app(Ageing::class)->summary(today())['totals']['outstanding']);
        $this->assertSame('1000.00', app(Ageing::class)->summary(today()->subDay())['totals']['outstanding']);

        // As of 50 days ago only the three oldest bills existed, aged from their due dates then.
        $past = app(Ageing::class)->summary(today()->subDays(50));
        $this->assertSame(['300.00', '400.00', '500.00', '1200.00'], [$past['totals']['not_due'], $past['totals']['1_30'], $past['totals']['90_plus'], $past['totals']['outstanding']]);

        $this->actingAs($this->rep)->get('/outstanding')->assertOk()->assertSee($this->customer->firm_name);
        $this->actingAs($this->rep)->get('/outstanding?view=invoices&as_of='.today()->subDays(50)->toDateString())->assertOk()->assertSee($oldest->invoice_number);
        $this->actingAs($this->rep)->get('/outstanding/export?view=invoices')->assertOk()->assertDownload();
        $this->actingAs($this->rep)->get('/outstanding?as_of='.today()->addDay()->toDateString())->assertSessionHasErrors('as_of');
    }

    public function test_opening_dues_can_be_entered_and_imported(): void
    {
        $this->actingAs($this->rep)->get('/opening-dues/create')->assertOk();
        $this->actingAs($this->rep)->post('/opening-dues', [
            'customer_id' => $this->customer->id, 'invoice_number' => 'old/77', 'invoice_date' => today()->subDays(100)->toDateString(),
            'due_date' => today()->subDays(70)->toDateString(), 'amount' => '12500.50',
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertTrue($invoice->is_opening);
        $this->assertSame(['OLD/77', '12500.50', 30], [$invoice->invoice_number, $invoice->balance, $invoice->credit_days]);
        $this->actingAs($this->rep)->get("/invoices/{$invoice->id}")->assertOk()->assertSee('Opening due');

        $second = Customer::factory()->create(['workspace_id' => $this->rep->workspace_id, 'code' => 'CU-0002', 'credit_days' => 15]);
        $bad = $this->csv([
            ['customer_code', 'invoice_number', 'invoice_date', 'amount', 'due_date'],
            ['CU-0001', 'A-1', '01-10-2026', '1000', ''],
            ['CU-9999', 'A-2', '01-10-2026', '500', ''],
            ['cu-0002', 'old/77', '31/02/2026', '-5', ''],
        ]);
        $this->actingAs($this->rep)->post('/opening-dues/import', ['file' => $bad])->assertSessionHas('importErrors', function ($errors) {
            $text = implode("\n", $errors);

            return str_contains($text, 'Row 3: No customer has code CU-9999') && str_contains($text, 'Row 4: invoice OLD/77 is already recorded')
                && str_contains($text, 'Row 4: invoice_date is not a date');
        });
        $this->assertSame(1, Invoice::count(), 'Nothing is imported when any row fails.');

        $good = $this->csv([
            ['customer_code', 'invoice_number', 'invoice_date', 'amount', 'due_date', 'credit_days'],
            ['CU-0001', 'A-1', '01-10-2026', '1000', '', ''],
            ['cu-0002', 'A-2', '2026-09-15', '2500.75', '', ''],
            ['CU-0002', 'A-3', '15-Aug-2026', '99', '', '45'],
        ]);
        $this->actingAs($this->rep)->post('/opening-dues/import', ['file' => $good])->assertSessionHasNoErrors()->assertRedirect('/outstanding');

        $this->assertSame(4, Invoice::where('is_opening', true)->count());
        $a2 = Invoice::where('invoice_number', 'A-2')->first();
        $this->assertSame([$second->id, '2026-09-30'], [$a2->customer_id, $a2->due_date->toDateString()]);
        $this->assertSame('2026-09-29', Invoice::where('invoice_number', 'A-3')->first()->due_date->toDateString());
        $this->actingAs($this->rep)->get('/opening-dues/import/template')->assertOk()->assertDownload();
    }

    public function test_permissions_and_isolation(): void
    {
        $invoice = $this->bill('1000');
        $receipt = $this->receive('400', [$invoice->id => '400']);

        $office = $this->backOffice(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($office)->get("/receipts/{$receipt->id}")->assertOk()->assertSee('Reverse receipt');
        $this->actingAs($office)->get('/receipts/create')->assertOk();

        $stranger = $this->executive();
        $this->actingAs($stranger)->get("/receipts/{$receipt->id}")->assertNotFound();
        $this->actingAs($stranger)->get("/customers/{$this->customer->id}/ledger")->assertNotFound();
        $this->actingAs($stranger)->post("/receipts/{$receipt->id}/reverse", ['reason' => 'mine now', 'lock_version' => 1])->assertNotFound();
        $this->actingAs($stranger)->post('/receipts', [
            'customer_id' => $this->customer->id, 'receipt_date' => today()->toDateString(), 'amount' => '1', 'mode' => 'cash',
        ])->assertSessionHasErrors('customer_id');
        $this->assertSame('0.00', app(Ageing::class)->summary(today())['totals']['outstanding'], 'Another workspace sees nothing.');

        $this->actingAs($this->rep)->get('/dashboard')->assertOk()->assertSee('Collected')->assertSee('₹400.00');
        $this->actingAs($this->rep)->get("/customers/{$this->customer->id}")->assertOk()->assertSee('Ledger');
    }
}
