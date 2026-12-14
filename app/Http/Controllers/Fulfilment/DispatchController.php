<?php

namespace App\Http\Controllers\Fulfilment;

use App\Enums\DispatchStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Order;
use App\Services\Fulfilment\DispatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DispatchController extends Controller
{
    public function __construct(private DispatchService $dispatches) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_merge(['all', 'overdue'], array_keys(DispatchStatus::options())))],
            'q' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $filters['status'] ??= 'all';
        $status = $filters['status'];

        $query = Dispatch::query()
            ->when($status === 'overdue', fn ($q) => $q->where('status', DispatchStatus::InTransit->value)->whereDate('expected_delivery_date', '<', today()))
            ->when(! in_array($status, ['all', 'overdue'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('dispatch_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('dispatch_date', '<=', $d))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('dispatch_number', 'like', "%{$term}%")
                ->orWhere('reference', 'like', "%{$term}%")
                ->orWhere('tracking_number', 'like', "%{$term}%")
                ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$term}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('firm_name', 'like', "%{$term}%"))));

        return view('dispatches.index', [
            'dispatches' => (clone $query)->with(['order:id,order_number', 'customer:id,firm_name'])
                ->orderByDesc('dispatch_date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'totalValue' => (string) (clone $query)->active()->sum('value'),
            'customers' => Customer::orderBy('firm_name')->pluck('firm_name', 'id'),
        ]);
    }

    public function create(Order $order): View|RedirectResponse
    {
        if (! $order->status->isOpen()) {
            return redirect()->route('orders.show', $order)->with('error', 'Only confirmed orders with pending quantity can be dispatched.');
        }

        return view('dispatches.create', ['order' => $order->load(['customer', 'lines'])]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'dispatch_date' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'transporter' => ['nullable', 'string', 'max:150'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:dispatch_date'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', 'integer', 'min:0'],
            'lines.*.free_qty' => ['nullable', 'integer', 'min:0'],
        ], [
            'dispatch_date.before_or_equal' => 'The dispatch date cannot be in the future.',
            'expected_delivery_date.after_or_equal' => 'Expected delivery cannot be before the dispatch date.',
        ]);

        $lines = $data['lines'];
        unset($data['lines']);
        $dispatch = $this->dispatches->create($order, $request->user(), $data, $lines);

        return redirect()->route('dispatches.show', $dispatch)->with('success', "Dispatch {$dispatch->dispatch_number} recorded.");
    }

    public function show(Dispatch $dispatch): View
    {
        $dispatch->load(['order', 'customer', 'user:id,name', 'lines.orderLine', 'invoices']);

        return view('dispatches.show', ['dispatch' => $dispatch]);
    }

    public function deliver(Request $request, Dispatch $dispatch): RedirectResponse
    {
        $data = $request->validate([
            'delivered_on' => ['required', 'date', 'before_or_equal:today'],
            'delivery_remarks' => ['nullable', 'string', 'max:500'],
            'lock_version' => ['required', 'integer'],
        ], ['delivered_on.before_or_equal' => 'The delivery date cannot be in the future.']);

        $this->dispatches->markDelivered($dispatch, $data['delivered_on'], $data['delivery_remarks'] ?? null, (int) $data['lock_version']);

        return redirect()->route('dispatches.show', $dispatch)->with('success', 'Delivery recorded.');
    }

    public function reverse(Request $request, Dispatch $dispatch): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'lock_version' => ['required', 'integer'],
        ], ['reason.required' => 'Give a reason for reversing the dispatch.']);

        $this->dispatches->reverse($dispatch, $data['reason'], (int) $data['lock_version']);

        return redirect()->route('dispatches.show', $dispatch)->with('success', 'Dispatch reversed. Its quantity is pending again on the order.');
    }
}
