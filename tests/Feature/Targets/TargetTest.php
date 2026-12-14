<?php

namespace Tests\Feature\Targets;

use App\Models\Doctor;
use App\Models\Receipt;
use App\Models\Target;
use Tests\Feature\Fulfilment\FulfilmentTestCase;

class TargetTest extends FulfilmentTestCase
{
    private function month(int $add = 0): string
    {
        return today()->startOfMonth()->addMonthsNoOverflow($add)->format('Y-m');
    }

    public function test_targets_are_set_validated_and_measured(): void
    {
        $admin = $this->admin(['workspace_id' => $this->rep->workspace_id]);
        $a = $this->product(['name' => 'Alpha 10']);
        $b = $this->product(['name' => 'Beta 20']);

        // Validation: something to aim for, each product once, one target per person per month.
        $this->actingAs($admin)->post('/targets', ['user_id' => $this->rep->id, 'month' => $this->month()])->assertSessionHasErrors('order_value');
        $this->actingAs($admin)->post('/targets', ['user_id' => $this->rep->id, 'month' => $this->month(), 'products' => [
            ['product_id' => $a->id, 'qty' => 5], ['product_id' => $a->id, 'qty' => 6],
        ]])->assertSessionHasErrors('products.1.product_id');

        $this->actingAs($admin)->post('/targets', [
            'user_id' => $this->rep->id, 'month' => $this->month(), 'order_value' => '2000', 'collection_value' => '1000', 'meetings' => '2',
            'products' => [['product_id' => $a->id, 'qty' => '20', 'value' => '2000'], ['product_id' => '', 'qty' => '']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/targets', ['user_id' => $this->rep->id, 'month' => $this->month(), 'meetings' => '9'])->assertSessionHasErrors('user_id');
        $this->actingAs($admin)->post('/targets', ['user_id' => '', 'month' => $this->month(), 'order_value' => '50000'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/targets', ['user_id' => '', 'month' => $this->month(), 'order_value' => '1'])->assertSessionHasErrors('user_id');
        $target = Target::where('user_id', $this->rep->id)->sole();
        $this->assertSame(1, $target->products()->count());

        // The rep's work this month: an order, collections (one reversed), a meeting. A colleague's order doesn't count.
        $order = $this->confirmedOrder([[$a, 10, '100'], [$b, 5, '100']]); // 1120 + 560
        $order->forceFill(['order_date' => today()])->save();
        $colleague = $this->executive(['workspace_id' => $this->rep->workspace_id]);
        $other = $this->confirmedOrder([[$a, 50, '100']]);
        $other->forceFill(['order_date' => today(), 'user_id' => $colleague->id])->save();

        $receive = function (string $amount) {
            $this->actingAs($this->rep)->post('/receipts', [
                'customer_id' => $this->customer->id, 'receipt_date' => today()->toDateString(), 'amount' => $amount,
                'mode' => 'cash', 'allocations' => [], 'idempotency_key' => fake()->uuid(),
            ])->assertSessionHasNoErrors();

            return Receipt::latest('id')->firstOrFail();
        };
        $receive('700');
        $bounced = $receive('400');
        $this->actingAs($this->rep)->post("/receipts/{$bounced->id}/reverse", ['reason' => 'Wrong entry', 'lock_version' => $bounced->lock_version]);

        $doctor = Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($this->rep)->post('/visits', ['contact' => "doctor:{$doctor->id}", 'visited_at' => now()->subMinutes(5)->format('Y-m-d\TH:i'), 'purpose' => 'promotion', 'outcome' => 'interest'])
            ->assertSessionHasNoErrors();

        // Report for this month.
        $result = null;
        $this->actingAs($this->rep)->get('/reports/targets?period=month')->assertOk()
            ->assertViewHas('result', function ($r) use (&$result) { $result = $r; return true; });
        $rows = collect($result['tables'][0]['rows'])->keyBy(0);
        $this->assertSame(['2000.00', '1680.00', 84.0, '1000.00', '700.00', 70.0, 2, 1, 50.0], array_slice($rows[$this->rep->name], 2));
        $this->assertSame('7280.00', $rows['Whole team'][3], 'The team target counts everyone’s orders.');
        $this->assertSame(['2000.00', '1680.00', 84.0], array_slice($result['tables'][0]['totals'], 2, 3), 'Totals add up executives only.');
        $this->assertSame([20, 10, 50.0, '2000.00', '1120.00', 56.0], array_slice($result['tables'][1]['rows'][0], 3));
        $this->assertSame('0 / 1', $result['summary'][3]['value']);

        // Dashboard shows the rep's own target.
        $this->actingAs($this->rep)->get('/dashboard')->assertOk()->assertSee('Orders target · mine')->assertSee('84%');

        // Targets page: admin only; achievement so far shown.
        $this->actingAs($this->rep)->get('/targets')->assertForbidden();
        $this->actingAs($admin)->get('/targets')->assertOk()->assertSee($this->rep->name)->assertSee('₹1,680.00');

        // Edit: removing the product line deletes it.
        $this->actingAs($admin)->put("/targets/{$target->id}", ['user_id' => $this->rep->id, 'month' => $this->month(), 'order_value' => '3000', 'products' => []])
            ->assertSessionHasNoErrors();
        $this->assertSame([null, 0], [$target->fresh()->meetings, $target->products()->count()]);

        // Copy to next month, once.
        $this->actingAs($admin)->post('/targets/copy', ['month' => $this->month(1)])->assertSessionHasNoErrors();
        $this->assertSame(2, Target::whereDate('month', today()->startOfMonth()->addMonthNoOverflow())->count());
        $this->actingAs($admin)->post('/targets/copy', ['month' => $this->month(1)]);
        $this->assertSame(4, Target::count());

        // Another workspace sees none of it.
        $outsider = $this->admin();
        $this->actingAs($outsider)->get("/targets/{$target->id}/edit")->assertNotFound();
        $this->actingAs($outsider)->get('/reports/targets?period=month')->assertOk()->assertViewHas('result', fn ($r) => $r['tables'][0]['rows'] === []);
    }
}
