<?php

namespace Tests\Feature\Tasks;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Task;
use App\Models\User;
use App\Services\Fulfilment\InvoiceService;
use App\Services\Tasks\FollowUpEngine;
use App\Support\WorkspaceContext;
use Tests\Feature\Fulfilment\FulfilmentTestCase;

class TaskTest extends FulfilmentTestCase
{
    private function engine(): array
    {
        $this->actingAs($this->rep);

        return app(FollowUpEngine::class)->run();
    }

    public function test_engine_raises_follow_ups_once_and_closes_them_when_resolved(): void
    {
        $doctor = Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id, 'next_visit_date' => today()->subDay()]);
        Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id, 'next_visit_date' => today()->addDays(3)]);

        $order = $this->confirmedOrder([[$this->product(), 10]]);
        $order->forceFill(['expected_dispatch_date' => today()->subDays(2)])->save();

        // Invoice due in two days: collection reminder from three days before due.
        $this->actingAs($this->rep);
        $invoice = app(InvoiceService::class)->createOpening($this->rep, [
            'customer_id' => $this->customer->id, 'invoice_number' => 'OB-1',
            'invoice_date' => today()->subDays(28)->toDateString(), 'credit_days' => 30, 'amount' => '5000',
        ]);

        $this->assertSame(['created' => 3, 'closed' => 0], $this->engine());
        $this->assertSame(['created' => 0, 'closed' => 0], $this->engine(), 'Running again raises nothing twice.');

        $visitTask = Task::where('type', TaskType::VisitDue)->sole();
        $this->assertTrue($visitTask->source->is($doctor));
        $this->assertSame(today()->subDay()->toDateString(), $visitTask->remind_on->toDateString());
        $this->assertTrue($visitTask->isOverdue());
        $this->assertNull($visitTask->assigned_to, 'System tasks go to the whole team.');

        $dispatchTask = Task::where('type', TaskType::DispatchFollowUp)->sole();
        $this->assertSame(today()->subDay()->toDateString(), $dispatchTask->due_date->toDateString());
        $collection = Task::where('type', TaskType::CollectionFollowUp)->sole();
        $this->assertSame($invoice->due_date->copy()->subDays(3)->toDateString(), $collection->remind_on->toDateString());

        // Visit rescheduled and invoice paid: both close on their own; the order task is dismissed by hand.
        $doctor->forceFill(['next_visit_date' => today()->addDays(7)])->save();
        $this->actingAs($this->rep)->post('/receipts', [
            'customer_id' => $this->customer->id, 'receipt_date' => today()->toDateString(), 'amount' => '5000',
            'mode' => 'cash', 'allocations' => [$invoice->id => '5000'], 'idempotency_key' => fake()->uuid(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->rep)->post("/tasks/{$dispatchTask->id}/dismiss")->assertSessionHasNoErrors();

        $this->assertSame(['created' => 0, 'closed' => 2], $this->engine());
        $visitTask->refresh();
        $this->assertSame(TaskStatus::Completed, $visitTask->status);
        $this->assertNull($visitTask->completed_by);
        $this->assertStringStartsWith('Closed automatically', $visitTask->resolution);
        $this->assertSame(TaskStatus::Completed, $collection->fresh()->status);
        $this->assertSame(TaskStatus::Cancelled, $dispatchTask->fresh()->status, 'A dismissed task stays dismissed.');
        $this->assertSame(3, Task::count(), 'A dismissed reminder is not raised again for the same date.');

        // A new expected date is a new reminder.
        $order->forceFill(['expected_dispatch_date' => today()->subDay()])->save();
        $this->assertSame(['created' => 1, 'closed' => 0], $this->engine());
    }

    public function test_custom_reminders_snooze_complete_and_lists(): void
    {
        $doctor = Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id]);

        $this->actingAs($this->rep)->get("/tasks/create?contact=doctor:{$doctor->id}")->assertOk()
            ->assertSee('value="doctor:'.$doctor->id.'" selected', false);
        $this->actingAs($this->rep)->post('/tasks', ['title' => 'Old', 'due_date' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors('due_date');
        $this->actingAs($this->rep)->post('/tasks', ['title' => 'Call', 'due_date' => today()->toDateString(), 'contact' => 'doctor:999999'])
            ->assertSessionHasErrors('contact');

        $this->actingAs($this->rep)->post('/tasks', [
            'title' => 'Send literature', 'notes' => 'Cardio range', 'due_date' => today()->toDateString(),
            'assigned_to' => $this->rep->id, 'contact' => "doctor:{$doctor->id}",
        ])->assertSessionHasNoErrors();
        $task = Task::sole();
        $this->assertSame([TaskType::Custom, $this->rep->id, $this->rep->id], [$task->type, $task->created_by, $task->assigned_to]);
        $this->assertTrue($task->source->is($doctor));

        $this->actingAs($this->rep)->get('/tasks')->assertOk()->assertSee('Send literature')->assertSee($doctor->name);
        $this->actingAs($this->rep)->get('/dashboard')->assertOk()->assertSee('1 task(s) due')->assertSee('Send literature');

        // Snooze: future only, at most 90 days.
        $this->actingAs($this->rep)->post("/tasks/{$task->id}/snooze", ['until' => today()->toDateString()])->assertSessionHasErrors('until');
        $this->actingAs($this->rep)->post("/tasks/{$task->id}/snooze", ['until' => today()->addDays(91)->toDateString()])->assertSessionHasErrors('until');
        $this->actingAs($this->rep)->post("/tasks/{$task->id}/snooze", ['until' => today()->addDays(3)->toDateString()])->assertSessionHasNoErrors();
        $task->refresh();
        $this->assertSame([TaskStatus::Snoozed, today()->addDays(3)->toDateString(), today()->toDateString()],
            [$task->status, $task->remind_on->toDateString(), $task->due_date->toDateString()]);
        $this->actingAs($this->rep)->get('/tasks')->assertViewHas('tasks', fn ($p) => $p->isEmpty());
        $this->actingAs($this->rep)->get('/tasks?view=upcoming')->assertViewHas('tasks', fn ($p) => $p->first()?->is($task));

        // Edit moves the date and reopens.
        $this->actingAs($this->rep)->put("/tasks/{$task->id}", ['title' => 'Send literature v2', 'due_date' => today()->toDateString(), 'assigned_to' => $this->rep->id])
            ->assertSessionHasNoErrors();
        $task->refresh();
        $this->assertSame([TaskStatus::Open, 'Send literature v2', null], [$task->status, $task->title, $task->source_id]);

        // Complete with a note; a closed task cannot be closed again or edited.
        $this->actingAs($this->rep)->post("/tasks/{$task->id}/complete", ['resolution' => 'Emailed PDF'])->assertSessionHasNoErrors();
        $task->refresh();
        $this->assertSame([TaskStatus::Completed, 'Emailed PDF', $this->rep->id], [$task->status, $task->resolution, $task->completed_by]);
        $this->actingAs($this->rep)->post("/tasks/{$task->id}/complete")->assertStatus(422);
        $this->actingAs($this->rep)->get("/tasks/{$task->id}/edit")->assertForbidden();
        $this->actingAs($this->rep)->get('/tasks?view=completed')->assertOk()->assertSee('Emailed PDF');
    }

    public function test_mine_filter_system_tasks_isolation_and_console_command(): void
    {
        $colleague = $this->executive(['workspace_id' => $this->rep->workspace_id]);
        $this->actingAs($colleague)->post('/tasks', ['title' => 'Colleague only', 'due_date' => today()->toDateString(), 'assigned_to' => $colleague->id]);
        $this->actingAs($colleague)->post('/tasks', ['title' => 'For the team', 'due_date' => today()->toDateString(), 'assigned_to' => '']);
        $this->actingAs($this->rep)->get('/tasks')->assertSee('For the team')->assertDontSee('Colleague only');
        $this->actingAs($this->rep)->get('/tasks?who=all')->assertSee('Colleague only');

        // System tasks cannot be edited.
        Doctor::factory()->create(['workspace_id' => $this->rep->workspace_id, 'next_visit_date' => today()]);
        $this->engine();
        $system = Task::where('type', TaskType::VisitDue)->sole();
        $this->actingAs($this->rep)->get("/tasks/{$system->id}/edit")->assertForbidden();

        // Another workspace: cannot see or touch these tasks; the daily command works per workspace.
        $outsider = $this->admin();
        Doctor::factory()->create(['workspace_id' => $outsider->workspace_id, 'next_visit_date' => today()]);
        $this->actingAs($outsider)->post("/tasks/{$system->id}/complete")->assertNotFound();
        $this->actingAs($outsider)->post('/tasks', ['title' => 'x', 'due_date' => today()->toDateString(), 'assigned_to' => $this->rep->id])
            ->assertSessionHasErrors('assigned_to');

        auth()->logout();
        $this->artisan('tasks:generate')->assertSuccessful();
        $this->assertSame(1, Task::withoutGlobalScopes()->where('workspace_id', $outsider->workspace_id)->count());
        $this->assertSame(1, Task::withoutGlobalScopes()->where('workspace_id', $this->rep->workspace_id)->where('type', 'visit_due')->count());
        $this->assertNull(WorkspaceContext::id(), 'The command leaves no workspace behind.');
    }
}
