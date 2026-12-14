<?php

namespace App\Services\Tasks;

use App\Enums\DispatchStatus;
use App\Enums\OrderStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Task;
use App\Models\Visit;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Raises follow-up tasks from the state of the business, and closes the ones no longer needed.
 *
 *   Next visit date (or a visit follow-up) reached    → Visit due
 *   Expected dispatch date missed, or order pending   → Dispatch follow-up
 *     7 days with no expected date; delivery overdue
 *   Invoice due within 3 days, or overdue             → Collection follow-up
 *
 * Each reminder has a key made of its source and due date. A key is raised once: a task the user
 * completed or dismissed is not raised again for the same source and due date.
 * Runs in the current workspace (signed-in user, or WorkspaceContext::runAs()).
 */
class FollowUpEngine
{
    public const COLLECTION_LEAD_DAYS = 3;

    public const PENDING_ORDER_DAYS = 7;

    /** @return array{created: int, closed: int} */
    public function run(?Carbon $today = null): array
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $wanted = $this->wanted($today);

        $existing = Task::whereIn('dedupe_key', array_keys($wanted))->pluck('dedupe_key')->flip();
        $created = 0;
        foreach ($wanted as $key => $attributes) {
            if ($existing->has($key)) {
                continue;
            }
            $task = new Task($attributes);
            $task->dedupe_key = $key;
            $task->remind_on = $attributes['due_date'];
            $task->save();
            $created++;
        }

        // System reminders whose condition has gone (visit logged, order dispatched, invoice paid…).
        $closed = 0;
        $stale = Task::pending()->where('type', '!=', TaskType::Custom->value)->whereNotNull('dedupe_key')
            ->whereNotIn('dedupe_key', array_keys($wanted) ?: ['-'])->get();
        foreach ($stale as $task) {
            $task->status = TaskStatus::Completed;
            $task->completed_at = now();
            $task->resolution = match ($task->type) {
                TaskType::VisitDue => 'Closed automatically: visit logged or rescheduled.',
                TaskType::DispatchFollowUp => 'Closed automatically: dispatched, delivered or rescheduled.',
                TaskType::CollectionFollowUp => 'Closed automatically: paid, credited or due date changed.',
                default => 'Closed automatically.',
            };
            $task->save();
            $closed++;
        }

        return ['created' => $created, 'closed' => $closed];
    }

    /** @return array<string, array<string, mixed>> dedupe key => task attributes */
    private function wanted(Carbon $today): array
    {
        $tasks = [];
        $add = function (string $key, TaskType $type, string $title, $source, Carbon $due) use (&$tasks) {
            $tasks[$key] = [
                'type' => $type, 'title' => mb_substr($title, 0, 200),
                'source_type' => $source->getMorphClass(), 'source_id' => $source->id,
                'due_date' => $due->toDateString(),
            ];
        };

        foreach (Doctor::active()->whereNotNull('next_visit_date')->whereDate('next_visit_date', '<=', $today)->get(['id', 'name', 'next_visit_date']) as $doctor) {
            $due = Carbon::parse($doctor->next_visit_date);
            $add("visit:doctor:{$doctor->id}:{$due->toDateString()}", TaskType::VisitDue, "Visit {$doctor->name}", $doctor, $due);
        }

        $customerFollowUps = Visit::openFollowUps()->whereNotNull('customer_id')->whereDate('next_follow_up_date', '<=', $today)
            ->selectRaw('customer_id, MIN(next_follow_up_date) as due')->groupBy('customer_id')->pluck('due', 'customer_id');
        foreach (Customer::active()->whereIn('id', $customerFollowUps->keys())->get(['id', 'firm_name']) as $customer) {
            $due = Carbon::parse($customerFollowUps[$customer->id]);
            $add("visit:customer:{$customer->id}:{$due->toDateString()}", TaskType::VisitDue, "Follow up with {$customer->firm_name}", $customer, $due);
        }

        $open = [OrderStatus::Confirmed->value, OrderStatus::PartiallyDispatched->value];
        foreach (Order::whereIn('status', $open)->with('customer:id,firm_name')->get() as $order) {
            if ($order->expected_dispatch_date) {
                if ($order->expected_dispatch_date->lt($today)) {
                    $add("dispatch:order:{$order->id}:{$order->expected_dispatch_date->toDateString()}", TaskType::DispatchFollowUp,
                        "Dispatch overdue: {$order->order_number} · {$order->customer->firm_name}", $order, $order->expected_dispatch_date->copy()->addDay());
                }
            } elseif ($order->confirmed_at && $order->confirmed_at->copy()->startOfDay()->addDays(self::PENDING_ORDER_DAYS)->lte($today)) {
                $due = $order->confirmed_at->copy()->startOfDay()->addDays(self::PENDING_ORDER_DAYS);
                $add("dispatch:order:{$order->id}:pending:{$due->toDateString()}", TaskType::DispatchFollowUp,
                    "Order pending dispatch for ".self::PENDING_ORDER_DAYS." days: {$order->order_number} · {$order->customer->firm_name}", $order, $due);
            }
        }

        foreach (Dispatch::where('status', DispatchStatus::InTransit->value)->whereDate('expected_delivery_date', '<', $today)->with('customer:id,firm_name')->get() as $dispatch) {
            $add("delivery:dispatch:{$dispatch->id}:{$dispatch->expected_delivery_date->toDateString()}", TaskType::DispatchFollowUp,
                "Confirm delivery: {$dispatch->dispatch_number} · {$dispatch->customer->firm_name}", $dispatch, $dispatch->expected_delivery_date->copy()->addDay());
        }

        $horizon = $today->copy()->addDays(self::COLLECTION_LEAD_DAYS);
        foreach (Invoice::outstanding()->whereDate('due_date', '<=', $horizon)->with('customer:id,firm_name')->get() as $invoice) {
            $due = $invoice->due_date->copy()->subDays(self::COLLECTION_LEAD_DAYS)->max($invoice->invoice_date);
            $add("collection:invoice:{$invoice->id}:{$invoice->due_date->toDateString()}", TaskType::CollectionFollowUp,
                "Collect ".Money::inr($invoice->balance)." · {$invoice->invoice_number} · {$invoice->customer->firm_name}", $invoice, $due);
        }

        return $tasks;
    }
}
