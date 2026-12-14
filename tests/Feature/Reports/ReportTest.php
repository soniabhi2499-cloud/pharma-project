<?php

namespace Tests\Feature\Reports;

use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Receipt;
use App\Models\SalesReturn;
use Tests\Feature\Fulfilment\FulfilmentTestCase;

class ReportTest extends FulfilmentTestCase
{
    /** Last 30 days, so test dates a few days back never fall outside the period. */
    private function range(array $extra = []): string
    {
        return http_build_query(array_merge(['period' => 'custom', 'from' => today()->subDays(30)->toDateString(), 'to' => today()->toDateString()], $extra));
    }

    private function report(string $report, array $extra = []): array
    {
        $result = null;
        $this->actingAs($this->rep)->get("/reports/{$report}?".$this->range($extra))->assertOk()
            ->assertViewHas('result', function ($r) use (&$result) {
                $result = $r;

                return true;
            });

        return $result;
    }

    public function test_sales_report_reconciles_with_orders_dispatches_invoices_and_returns(): void
    {
        $a = $this->product(['name' => 'Alpha 10']);
        $b = $this->product(['name' => 'Beta 20']);
        $order = $this->confirmedOrder([[$a, 10, '100'], [$b, 5, '200']]);
        $dispatch = $this->dispatch($order, [$a->id => 6, $b->id => 5]);
        $invoice = $this->invoice($order, [$a->id => 6, $b->id => 5], ['round_off' => '0.40']);
        $line = $invoice->lines()->where('product_id', $a->id)->firstOrFail();
        $this->actingAs($this->rep)->post('/returns', [
            'invoice_id' => $invoice->id, 'return_date' => today()->toDateString(), 'reason' => 'damaged', 'replacement' => '0',
            'lines' => [$line->id => ['qty' => 1]],
        ])->assertSessionHasNoErrors();

        // Totals match the documents themselves.
        $this->assertSame(['2240.00', '1792.00', '1792.40', '112.00'],
            [$order->fresh()->net_total, $dispatch->fresh()->value, $invoice->fresh()->total, SalesReturn::sole()->value]);

        $byProduct = $this->report('sales');
        $table = $byProduct['tables'][0];
        $this->assertSame([15, '2240.00', 11, '1792.00', 11, '1792.40', 1, '112.00'], array_slice($table['totals'], 3));
        $this->assertSame('Invoice round-off', end($table['rows'])[1]);
        $this->assertSame('Alpha 10', $table['rows'][0][1]['text'], 'Highest booked value first (tie keeps both).');

        $byCustomer = $this->report('sales', ['group' => 'customer']);
        $this->assertSame([15, '2240.00', 11, '1792.00', 11, '1792.40', 1, '112.00'], array_slice($byCustomer['tables'][0]['totals'], 4));
        $this->assertCount(1, $byCustomer['tables'][0]['rows'], 'Round-off folds into the customer row.');

        // One product: its own figures, without the invoice round-off.
        $one = $this->report('sales', ['product_id' => $b->id]);
        $this->assertSame([5, '1120.00', 5, '1120.00', 5, '1120.00', 0, '0.00'], array_slice($one['tables'][0]['totals'], 3));

        // Order & dispatch: 4 of Alpha still pending.
        $open = $this->report('order-dispatch');
        $this->assertSame([4, '448.00'], array_slice($open['tables'][0]['totals'], 8, 2));
        $this->assertSame('1792.00', $open['tables'][1]['totals'][4]);

        // A period before the activity shows nothing.
        $this->actingAs($this->rep)->get('/reports/sales?period=custom&from=2020-01-01&to=2020-01-31')->assertOk()->assertSee('No sales activity in this period.');

        // Excel export.
        $this->actingAs($this->rep)->get('/reports/sales?'.$this->range())->assertOk();
        $response = $this->actingAs($this->rep)->get('/reports/sales/export?'.$this->range(['group' => 'customer']));
        $response->assertOk();
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_dcr_and_coverage(): void
    {
        $doctor = Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id, 'visit_frequency' => 2]);
        $other = Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id, 'visit_frequency' => 1]);
        Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id, 'visit_frequency' => null]);
        $chemist = Customer::factory()->create(['workspace_id' => $this->rep->workspace_id, 'type' => 'chemist']);
        $product = $this->product(['name' => 'Gamma 5']);

        $this->actingAs($this->rep)->post('/beat-plans/add', ['contact' => "doctor:{$doctor->id}", 'date' => today()->toDateString()])->assertSessionHasNoErrors();
        $item = \App\Models\BeatPlanItem::sole();

        $visit = fn (string $contact, string $outcome, array $extra = []) => $this->actingAs($this->rep)->post('/visits', array_merge([
            'contact' => $contact, 'visited_at' => now()->subHour()->format('Y-m-d\TH:i'), 'purpose' => 'promotion', 'outcome' => $outcome,
        ], $extra))->assertSessionHasNoErrors();
        $visit("doctor:{$doctor->id}", 'interest', ['beat_plan_item_id' => $item->id, 'products' => [['product_id' => $product->id, 'samples_qty' => 3, 'interest' => 'high']]]);
        $visit("doctor:{$other->id}", 'not_available');
        $visit("customer:{$chemist->id}", 'order_enquiry');

        $dcr = $this->report('dcr', ['period' => 'today']);
        $day = $dcr['tables'][0]['totals'];
        // Planned, done, missed, meetings, doctors, stockists, chemists, not met, unplanned.
        $this->assertSame([1, 1, 0, 2, 1, 0, 1, 1, 2], array_slice($day, 1));
        $this->assertSame(['Gamma 5', 1, 1, 3, 1], array_slice($dcr['tables'][2]['rows'][0], 1));
        $this->assertCount(3, $dcr['tables'][3]['rows']);
        $this->assertSame(1, $this->report('dcr', ['period' => 'today', 'type' => 'doctor'])['tables'][0]['totals'][9], 'Type filter: one unplanned doctor visit.');

        $coverage = $this->report('coverage', ['period' => 'month']);
        $rows = collect($coverage['tables'][0]['rows'])->keyBy(fn ($r) => $r[0]['text']);
        $this->assertSame([2, 1, 50.0], array_slice($rows[$doctor->name], 4, 3));
        $this->assertSame([1, 0, 0.0, 1], array_slice($rows[$other->name], 4, 4));
        $this->assertSame('33.3%', $coverage['summary'][0]['value'], '1 of 3 planned meetings.');
        $notMet = $this->report('coverage', ['period' => 'month', 'show' => 'not_met'])['tables'][0];
        $this->assertCount(2, $notMet['rows'], 'The doctor not met plus the one without a target.');
        $this->assertSame([1, 0], array_slice($notMet['totals'], 4, 2));
    }

    public function test_collections_by_mode_excludes_reversed(): void
    {
        $this->actingAs($this->rep);
        $invoice = app(\App\Services\Fulfilment\InvoiceService::class)->createOpening($this->rep, [
            'customer_id' => $this->customer->id, 'invoice_number' => 'OB-9',
            'invoice_date' => today()->subDays(10)->toDateString(), 'credit_days' => 30, 'amount' => '3000',
        ]);
        $receive = function (string $amount, string $mode, array $allocations = [], ?string $ref = null) {
            $this->actingAs($this->rep)->post('/receipts', [
                'customer_id' => $this->customer->id, 'receipt_date' => today()->toDateString(), 'amount' => $amount,
                'mode' => $mode, 'reference' => $ref, 'allocations' => $allocations, 'idempotency_key' => fake()->uuid(),
            ])->assertSessionHasNoErrors();

            return Receipt::latest('id')->firstOrFail();
        };
        $receive('1000', 'cash', [$invoice->id => '1000']);
        $receive('500', 'upi', [], 'UPI-77');
        $bounced = $receive('300', 'bank_transfer', [], 'UTR-1');
        $this->actingAs($this->rep)->post("/receipts/{$bounced->id}/reverse", ['reason' => 'Wrong customer', 'lock_version' => $bounced->lock_version])->assertSessionHasNoErrors();

        $result = $this->report('collections');
        $this->assertSame(['Total', 2, '1500.00', '1000.00', '500.00', 100.0], $result['tables'][0]['totals']);
        $this->assertCount(2, $result['tables'][0]['rows']);
        $this->assertCount(3, $result['tables'][1]['rows'], 'Reversed receipts are listed…');
        $this->assertSame('₹300.00', $result['summary'][3]['value'], '…and reported apart.');
        $this->assertStringContainsString('OB-9', $result['tables'][1]['rows'][0][8]);

        $this->assertSame('1000.00', $this->report('collections', ['mode' => 'cash'])['tables'][0]['totals'][2]);
    }

    public function test_dashboard_period_filter_validation_and_isolation(): void
    {
        $product = $this->product();
        $this->confirmedOrder([[$product, 1, '100']]); // dated five days ago: 112.00 incl. GST

        $this->actingAs($this->rep)->get('/dashboard?period=today')->assertOk()->assertViewHas('orders', fn ($o) => $o['net'] === '0.00' || (float) $o['net'] === 0.0);
        $this->actingAs($this->rep)->get('/dashboard?'.$this->range())->assertOk()
            ->assertViewHas('orders', fn ($o) => (float) $o['net'] === 112.0)->assertSee('₹112.00');
        $this->actingAs($this->rep)->get('/dashboard?period=custom&from=2026-02-10&to=2026-02-01')->assertSessionHasErrors('to');
        $this->actingAs($this->rep)->get('/dashboard?period=custom&from=2020-01-01&to=2026-01-01')->assertSessionHasErrors('to');
        $this->actingAs($this->rep)->get('/dashboard?period=nonsense')->assertOk()->assertViewHas('period', fn ($p) => $p->key === 'month');

        $this->actingAs($this->rep)->get('/reports')->assertOk()->assertSee('Daily call report')->assertSee('Outstanding &amp; ageing', false);
        $this->actingAs($this->rep)->get('/reports/unknown')->assertNotFound();
        $this->actingAs($this->rep)->get('/reports/order-dispatch')->assertOk()->assertSee('Print / Save as PDF');

        // Another workspace sees none of this data and cannot filter by this workspace's customer.
        $outsider = $this->admin();
        $this->actingAs($outsider)->get('/reports/sales?'.$this->range())->assertOk()->assertViewHas('result', fn ($r) => $r['tables'][0]['rows'] === []);
        $this->actingAs($outsider)->get('/reports/sales?'.$this->range(['customer_id' => $this->customer->id]))->assertSessionHasErrors('customer_id');
        $this->actingAs($outsider)->get('/dashboard?'.$this->range())->assertOk()->assertViewHas('orders', fn ($o) => (float) $o['net'] === 0.0);
    }
}
