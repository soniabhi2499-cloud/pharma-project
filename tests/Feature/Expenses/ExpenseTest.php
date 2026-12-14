<?php

namespace Tests\Feature\Expenses;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    private User $rep;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->rep = $this->executive();
        $this->office = $this->backOffice(['workspace_id' => $this->rep->workspace_id]);
        $this->rep->workspace->forceFill(['expense_km_rate' => '5'])->save();
    }

    private function submit(User $user, array $data): Expense
    {
        $this->actingAs($user)->post('/expenses', array_merge(['expense_date' => today()->toDateString(), 'category' => 'food', 'amount' => '100'], $data))
            ->assertSessionHasNoErrors();

        return Expense::latest('id')->firstOrFail();
    }

    public function test_claims_are_submitted_with_km_rate_and_bills_and_stay_private(): void
    {
        // Travel with km: amount comes from km × rate, whatever was typed.
        $travel = $this->submit($this->rep, [
            'category' => 'travel', 'km' => '42.5', 'amount' => '9999', 'from_place' => 'Indore', 'to_place' => 'Dewas',
            'bill' => UploadedFile::fake()->image('toll.jpg'),
        ]);
        $this->assertSame(['212.50', '5.00', 'Indore → Dewas'], [$travel->amount, $travel->km_rate, $travel->route()]);
        Storage::disk('local')->assertExists($travel->bill_path);
        $this->assertSame('toll.jpg', $travel->bill_name);

        // Other categories need an amount; no future dates; only photos and PDFs.
        $this->actingAs($this->rep)->post('/expenses', ['expense_date' => today()->toDateString(), 'category' => 'food'])->assertSessionHasErrors('amount');
        $this->actingAs($this->rep)->post('/expenses', ['expense_date' => today()->addDay()->toDateString(), 'category' => 'food', 'amount' => '50'])->assertSessionHasErrors('expense_date');
        $this->actingAs($this->rep)->post('/expenses', ['expense_date' => today()->toDateString(), 'category' => 'food', 'amount' => '50',
            'bill' => UploadedFile::fake()->create('bill.exe', 10)])->assertSessionHasErrors('bill');

        // Edit with the right version only.
        $food = $this->submit($this->rep, ['amount' => '150']);
        $this->actingAs($this->rep)->put("/expenses/{$food->id}", ['expense_date' => today()->toDateString(), 'category' => 'food', 'amount' => '180', 'lock_version' => 0])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->rep)->from("/expenses/{$food->id}/edit")->put("/expenses/{$food->id}", ['expense_date' => today()->toDateString(), 'category' => 'food', 'amount' => '190', 'lock_version' => 0])
            ->assertSessionHasErrors('expense');
        $this->assertSame('180.00', $food->fresh()->amount);

        // Owner and approvers see it; a colleague does not.
        $colleague = $this->executive(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($this->rep)->get("/expenses/{$travel->id}/bill")->assertOk();
        $this->actingAs($this->office)->get("/expenses/{$travel->id}")->assertOk()->assertSee('Approve');
        $this->actingAs($colleague)->get("/expenses/{$travel->id}")->assertNotFound();
        $this->actingAs($colleague)->get("/expenses/{$travel->id}/bill")->assertNotFound();
        $this->actingAs($colleague)->get('/expenses?status=all')->assertOk()->assertViewHas('expenses', fn ($p) => $p->isEmpty());
        $this->actingAs($colleague)->get("/expenses/{$food->id}/edit")->assertForbidden();
        $this->actingAs($this->office)->get('/expenses')->assertOk()->assertViewHas('expenses', fn ($p) => $p->count() === 2);

        // Withdrawing removes the claim and its bill.
        $path = $travel->bill_path;
        $this->actingAs($this->rep)->delete("/expenses/{$travel->id}", ['lock_version' => $travel->lock_version])->assertSessionHasNoErrors();
        $this->assertNull(Expense::find($travel->id));
        Storage::disk('local')->assertMissing($path);

        // Another workspace.
        $this->actingAs($this->admin())->get("/expenses/{$food->id}")->assertNotFound();
    }

    public function test_approval_rules_bulk_and_report(): void
    {
        $travel = $this->submit($this->rep, ['category' => 'travel', 'km' => '40']); // 200.00
        $food = $this->submit($this->rep, ['amount' => '150']);

        // Executives cannot approve.
        $this->actingAs($this->rep)->post("/expenses/{$travel->id}/approve")->assertForbidden();

        // Approving less needs a note; never more than claimed.
        $this->actingAs($this->office)->post("/expenses/{$travel->id}/approve", ['approved_amount' => '180'])->assertSessionHasErrors('review_note');
        $this->actingAs($this->office)->post("/expenses/{$travel->id}/approve", ['approved_amount' => '250'])->assertSessionHasErrors('approved_amount');
        $this->actingAs($this->office)->post("/expenses/{$travel->id}/approve", ['approved_amount' => '180', 'review_note' => 'Toll not covered', 'lock_version' => 0])
            ->assertSessionHasNoErrors();
        $travel->refresh();
        $this->assertSame([ExpenseStatus::Approved, '180.00', $this->office->id], [$travel->status, $travel->approved_amount, $travel->reviewed_by]);
        $this->actingAs($this->office)->post("/expenses/{$travel->id}/reject", ['review_note' => 'x'])->assertSessionHasErrors('expense');
        $this->actingAs($this->rep)->get("/expenses/{$travel->id}/edit")->assertForbidden();
        $this->actingAs($this->rep)->put("/expenses/{$travel->id}", ['expense_date' => today()->toDateString(), 'category' => 'food', 'amount' => '1'])
            ->assertSessionHasErrors('expense');

        // Rejecting needs a reason.
        $this->actingAs($this->office)->post("/expenses/{$food->id}/reject", [])->assertSessionHasErrors('review_note');
        $this->actingAs($this->office)->post("/expenses/{$food->id}/reject", ['review_note' => 'Personal meal'])->assertSessionHasNoErrors();
        $this->assertSame(ExpenseStatus::Rejected, $food->fresh()->status);

        // Nobody approves their own claim; bulk approval skips it.
        $own = $this->submit($this->office, ['amount' => '90']);
        $this->actingAs($this->office)->post("/expenses/{$own->id}/approve")->assertSessionHasErrors('expense');
        $a = $this->submit($this->rep, ['amount' => '60']);
        $b = $this->submit($this->rep, ['category' => 'lodging', 'amount' => '1200']);
        $this->actingAs($this->office)->post('/expenses/approve', ['ids' => [$a->id, $b->id, $own->id, $food->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '2 expense(s) approved') && str_contains($m, '2 skipped'));
        $this->assertSame(['1200.00', ExpenseStatus::Pending], [$b->fresh()->approved_amount, $own->fresh()->status]);

        // Report: approvers see everyone; an executive only their own, whatever they ask for.
        $grab = function (User $user, string $query = '') {
            $result = null;
            $this->actingAs($user)->get('/reports/expenses?period=today'.$query)->assertOk()
                ->assertViewHas('result', function ($r) use (&$result) { $result = $r; return true; });

            return $result;
        };
        $all = $grab($this->office);
        // Claims, claimed, approved, pending, rejected, km.
        $this->assertSame(['Total', 5, '1700.00', '1440.00', '90.00', '150.00', '40'], $all['tables'][0]['totals']);
        $this->assertSame('₹1,440.00', $all['summary'][1]['value']);
        $mine = $grab($this->rep, '&user_id='.$this->office->id);
        $this->assertSame(['Total', 4, '1610.00', '1440.00', '0.00', '150.00', '40'], $mine['tables'][0]['totals']);
        $this->actingAs($this->rep)->get('/reports/expenses/export?period=today')->assertOk();

        $this->actingAs($this->office)->get('/dashboard')->assertOk()->assertSee('Expenses to approve');
    }
}
