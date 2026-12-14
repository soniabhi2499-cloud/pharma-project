<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PlanItemStatus;
use App\Models\BeatPlan;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Doctor;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\Task;
use App\Models\Target;
use App\Models\Expense;
use App\Enums\ExpenseStatus;
use App\Services\Targets\Achievement;
use App\Models\Visit;
use App\Services\Receivables\Ageing;
use App\Services\Reports\MeetingSummary;
use App\Services\Tasks\FollowUpEngine;
use App\Support\Money;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, FollowUpEngine $engine, Ageing $ageing): View
    {
        $user = $request->user()->load('workspace');
        $period = Period::fromRequest($request);
        $openStatuses = [OrderStatus::Confirmed->value, OrderStatus::PartiallyDispatched->value];

        $data = ['user' => $user, 'workspace' => $user->workspace, 'period' => $period];

        if ($user->can('tasks.manage')) {
            $engine->run();
            $due = Task::due()->for($user);
            $data['tasks'] = [
                'due' => (clone $due)->count(),
                'overdue' => (clone $due)->whereDate('remind_on', '<', today())->count(),
                'list' => (clone $due)->with('source')->orderBy('remind_on')->orderBy('id')->limit(6)->get(),
            ];
        }

        if ($user->can('visits.view')) {
            $todayPlan = BeatPlan::where('user_id', $user->id)->whereDate('plan_date', today())->with('items')->first();
            $data['field'] = [
                'planned' => $todayPlan?->items->count() ?? 0,
                'completed' => $todayPlan?->items->where('status', PlanItemStatus::Completed)->count() ?? 0,
                'pending' => $todayPlan?->items->where('status', PlanItemStatus::Planned)->count() ?? 0,
                'visits_today' => Visit::where('user_id', $user->id)->whereDate('visited_at', today())->count(),
                'follow_ups_due' => Visit::openFollowUps()->whereDate('next_follow_up_date', '<=', today())->count(),
                'meetings' => MeetingSummary::of(Visit::query()->whereBetween('visited_at', $period->between())),
            ];
        }

        if ($user->can('orders.view')) {
            $booked = Order::whereIn('status', array_map(fn ($s) => $s->value, OrderStatus::booked()))
                ->whereDate('order_date', '>=', $period->from)->whereDate('order_date', '<=', $period->to);
            $data['orders'] = [
                'net' => (string) (clone $booked)->sum('net_total'),
                'count' => (clone $booked)->where('status', '!=', OrderStatus::Cancelled->value)->count(),
                'cancelled' => (string) (clone $booked)->sum('cancelled_total'),
                'open' => Order::whereIn('status', $openStatuses)->count(),
                'drafts' => Order::where('status', OrderStatus::Draft->value)->where('user_id', $user->id)->count(),
            ];
        }

        if ($user->can('fulfilment.view')) {
            $dispatched = Dispatch::active()->whereDate('dispatch_date', '>=', $period->from)->whereDate('dispatch_date', '<=', $period->to);
            $data['fulfilment'] = [
                'dispatched' => (string) (clone $dispatched)->sum('value'),
                'dispatch_count' => (clone $dispatched)->count(),
                // What is still to be dispatched on open orders right now, at booked prices.
                'pending_value' => (string) OrderLine::query()
                    ->whereHas('order', fn ($q) => $q->whereIn('status', $openStatuses))
                    ->get(['qty', 'line_total', 'cancelled_qty', 'dispatched_qty', 'replacement_qty'])
                    ->reduce(fn ($sum, OrderLine $l) => Money::add($sum, $l->valueOf(max(0, $l->pendingQty()))), '0.00'),
                'in_transit_overdue' => Dispatch::where('status', 'in_transit')->whereDate('expected_delivery_date', '<', today())->count(),
            ];
        }

        if ($user->can('payments.view')) {
            $collected = Receipt::active()->whereDate('receipt_date', '>=', $period->from)->whereDate('receipt_date', '<=', $period->to);
            $asOf = $period->asOf();
            $totals = $ageing->summary($asOf)['totals'];
            $data['receivables'] = [
                'collected' => (string) (clone $collected)->sum('amount'),
                'receipts' => (clone $collected)->count(),
                'as_of' => $asOf,
                'outstanding' => $totals['outstanding'],
                'overdue' => $totals['overdue'],
                'over_90' => $totals['90_plus'],
                'advances' => $totals['advance'],
            ];
        }

        // This month's target for the user (or the team target for an admin with none of their own).
        $target = Target::whereDate('month', today()->startOfMonth())->where('user_id', $user->id)->first()
            ?? ($user->can('targets.manage') ? Target::whereDate('month', today()->startOfMonth())->whereNull('user_id')->first() : null);
        if ($target) {
            $data['target'] = ['target' => $target, 'done' => Achievement::of($target, null, today())];
        }

        if ($user->can('expenses.manage')) {
            $pending = Expense::where('status', ExpenseStatus::Pending->value);
            $data['expenses'] = [
                'approver' => $user->can('expenses.approve'),
                'to_review' => $user->can('expenses.approve') ? (clone $pending)->where('user_id', '!=', $user->id)->count() : 0,
                'to_review_amount' => $user->can('expenses.approve') ? (string) (clone $pending)->where('user_id', '!=', $user->id)->sum('amount') : '0',
                'mine_pending' => (string) (clone $pending)->where('user_id', $user->id)->sum('amount'),
            ];
        }

        if ($user->can('masters.view')) {
            $data['masters'] = [
                ['label' => 'Doctors', 'count' => Doctor::active()->count(), 'route' => 'doctors.index'],
                ['label' => 'Stockists', 'count' => Customer::active()->where('type', 'stockist')->count(), 'route' => 'customers.index', 'query' => ['type' => 'stockist']],
                ['label' => 'Chemists', 'count' => Customer::active()->where('type', 'chemist')->count(), 'route' => 'customers.index', 'query' => ['type' => 'chemist']],
                ['label' => 'Products', 'count' => Product::active()->count(), 'route' => 'products.index'],
            ];
        }

        return view('dashboard', $data);
    }
}
