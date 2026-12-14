<?php

namespace App\Http\Controllers\Orders;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\OrderHeaderRequest;
use App\Http\Requests\Orders\OrderRequest;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\Visit;
use App\Services\Orders\OrderService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_merge(['open', 'all'], array_keys(OrderStatus::options())))],
            'q' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $filters['status'] ??= 'all';

        $base = $this->filtered($filters, withStatus: false);
        $statusCounts = (clone $base)->toBase()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        $booked = (clone $base)->whereIn('status', array_map(fn ($s) => $s->value, OrderStatus::booked()));

        return view('orders.index', [
            'orders' => $this->filtered($filters)->with(['customer', 'doctor'])->withCount('lines')
                ->orderByDesc('order_date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'statusCounts' => $statusCounts,
            'bookedNet' => (string) ((clone $booked)->sum('net_total')),
            'bookedCount' => (clone $booked)->where('status', '!=', OrderStatus::Cancelled->value)->count(),
            'customers' => Customer::orderBy('firm_name')->pluck('firm_name', 'id'),
        ]);
    }

    public function create(Request $request): View
    {
        $order = new Order(['order_date' => today()]);
        $lines = [];

        if ($request->filled('visit')) {
            $visit = Visit::with(['doctor', 'customer', 'products'])->findOrFail($request->integer('visit'));
            $order->visit_id = $visit->id;
            $order->customer_id = $visit->customer_id ?? $visit->doctor?->preferred_stockist_id;
            $order->doctor_id = $visit->doctor_id;
            $lines = $visit->products->where('is_active', true)
                ->map(fn (Product $p) => ['product_id' => $p->id, 'qty' => $p->pivot->demand_qty])->values()->all();
        }
        if ($request->filled('customer')) {
            $order->customer_id = Customer::findOrFail($request->integer('customer'))->id;
        }
        if ($request->filled('doctor')) {
            $doctor = Doctor::findOrFail($request->integer('doctor'));
            $order->doctor_id = $doctor->id;
            $order->customer_id ??= $doctor->preferred_stockist_id;
        }

        return $this->form($order, $lines);
    }

    public function store(OrderRequest $request): RedirectResponse
    {
        $order = $this->orders->saveDraft($request->user(), $request->orderHeader(), $request->validated('lines'));

        if ($request->input('action') === 'confirm') {
            $order = $this->orders->confirm($order);

            return redirect()->route('orders.show', $order)->with('success', "Order {$order->order_number} confirmed.");
        }

        return redirect()->route('orders.show', $order)->with('success', 'Draft saved. Confirm it to book the order.');
    }

    public function show(Order $order): View
    {
        $order->load(['customer', 'doctor', 'visit', 'user:id,name', 'lines.cancellations.user:id,name', 'events.user:id,name',
            'dispatches', 'invoices', 'returns']);

        return view('orders.show', ['order' => $order, 'whatsapp' => $this->whatsappUrl($order)]);
    }

    public function edit(Order $order): View
    {
        if (! $order->isDraft()) {
            $order->load(['customer', 'lines']);

            return view('orders.edit-details', [
                'order' => $order,
                'doctors' => $this->doctorOptions($order->doctor_id),
            ]);
        }

        $lines = $order->lines->map(fn (OrderLine $l) => [
            'product_id' => $l->product_id,
            'qty' => $l->qty,
            'free_qty' => $l->free_qty ?: null,
            'rate' => $l->rate,
            'discount_percent' => (float) $l->discount_percent ? $l->discount_percent : null,
        ])->all();

        return $this->form($order, $lines);
    }

    /** Saves a draft (and confirms it when asked). */
    public function update(OrderRequest $request, Order $order): RedirectResponse
    {
        $order = $this->orders->saveDraft($request->user(), $request->orderHeader(), $request->validated('lines'), $order, $request->lockVersion());

        if ($request->input('action') === 'confirm') {
            $order = $this->orders->confirm($order);

            return redirect()->route('orders.show', $order)->with('success', "Order {$order->order_number} confirmed.");
        }

        return redirect()->route('orders.show', $order)->with('success', 'Draft saved.');
    }

    /** Expected dispatch, doctor reference and remarks of a confirmed order. */
    public function updateDetails(OrderHeaderRequest $request, Order $order): RedirectResponse
    {
        $this->orders->updateHeader($order, $request->validated() + ['doctor_id' => null], (int) $request->validated('lock_version'));

        return redirect()->route('orders.show', $order)->with('success', 'Order details updated.');
    }

    public function confirm(Request $request, Order $order): RedirectResponse
    {
        $order = $this->orders->confirm($order, $request->filled('lock_version') ? $request->integer('lock_version') : null);

        return redirect()->route('orders.show', $order)->with('success', "Order {$order->order_number} confirmed.");
    }

    public function destroy(Order $order): RedirectResponse
    {
        $this->orders->discard($order);

        return redirect()->route('orders.index')->with('success', 'Draft discarded.');
    }

    public function cancelForm(Order $order): View|RedirectResponse
    {
        if (! $order->status->isOpen()) {
            return redirect()->route('orders.show', $order)->with('error', 'Nothing is pending on this order.');
        }

        return view('orders.cancel', ['order' => $order->load(['customer', 'lines'])]);
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:lines,all'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'lines' => ['array'],
            'lines.*.qty' => ['nullable', 'integer', 'min:0'],
            'lines.*.free_qty' => ['nullable', 'integer', 'min:0'],
            'lock_version' => ['required', 'integer'],
        ], ['reason.required' => 'Give a reason for the cancellation.']);

        $order = $data['mode'] === 'all'
            ? $this->orders->cancelRemaining($order, $request->user(), $data['reason'], (int) $data['lock_version'])
            : $this->orders->cancelQuantities($order, $request->user(), $data['lines'] ?? [], $data['reason'], (int) $data['lock_version']);

        return redirect()->route('orders.show', $order)->with('success', $order->status === OrderStatus::Cancelled
            ? 'Order cancelled.'
            : 'Quantities cancelled. Net order value is now '.Money::inr($order->net_total).'.');
    }

    public function print(Order $order): View
    {
        return view('orders.print', ['order' => $order->load(['customer', 'doctor', 'lines', 'workspace', 'user:id,name'])]);
    }

    /** @param list<array<string, mixed>> $lines */
    private function form(Order $order, array $lines): View
    {
        $productIds = array_column($lines, 'product_id');
        $products = Product::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $productIds))
            ->orderBy('name')->get();

        $customers = Customer::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $order->customer_id))
            ->orderBy('firm_name')->get();

        return view('orders.form', [
            'order' => $order,
            'lines' => $lines,
            'customerOptions' => [
                'Stockists' => $customers->where('type.value', 'stockist')->mapWithKeys(fn ($c) => [$c->id => $c->firm_name.($c->city ? ' · '.$c->city : '')])->all(),
                'Chemists' => $customers->where('type.value', 'chemist')->mapWithKeys(fn ($c) => [$c->id => $c->firm_name.($c->city ? ' · '.$c->city : '')])->all(),
            ],
            'customerTypes' => $customers->mapWithKeys(fn ($c) => [$c->id => $c->type->value])->all(),
            'doctors' => $this->doctorOptions($order->doctor_id),
            'products' => $products,
            'productData' => $products->mapWithKeys(fn (Product $p) => [$p->id => [
                'stockist_rate' => $p->stockist_rate, 'retailer_rate' => $p->retailer_rate,
                'mrp' => $p->mrp, 'gst' => $p->gstValue(), 'scheme' => $p->scheme,
            ]])->all(),
        ]);
    }

    /** @return array<int, string> */
    private function doctorOptions(?int $include): array
    {
        return Doctor::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $include))
            ->orderBy('name')->get(['id', 'name', 'city'])
            ->mapWithKeys(fn ($d) => [$d->id => $d->name.($d->city ? ' · '.$d->city : '')])->all();
    }

    private function filtered(array $filters, bool $withStatus = true): Builder
    {
        $status = $filters['status'] ?? 'all';

        return Order::query()
            ->when($withStatus && $status === 'open', fn ($q) => $q->whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::PartiallyDispatched->value]))
            ->when($withStatus && ! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['doctor_id'] ?? null, fn ($q, $id) => $q->where('doctor_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('order_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('order_date', '<=', $d))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('order_number', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->where('firm_name', 'like', "%{$term}%"))));
    }

    /** A wa.me link with a plain-text order summary, addressed to the customer when their mobile is known. */
    private function whatsappUrl(Order $order): string
    {
        $text = collect([
            ($order->order_number ? 'Order '.$order->order_number : 'Draft order').' · '.$order->order_date->format('d M Y'),
            $order->customer->firm_name,
            '',
        ])->merge($order->lines->map(fn (OrderLine $l) => '• '.$l->product_name.($l->pack_size ? " {$l->pack_size}" : '')
            .' × '.($l->qty - $l->cancelled_qty).($l->free_qty - $l->cancelled_free_qty ? ' + '.($l->free_qty - $l->cancelled_free_qty).' free' : '')
            .' @ '.Money::inr($l->rate)))
            ->merge(['', 'Total (incl. GST): '.Money::inr($order->net_total)])
            ->merge($order->expected_dispatch_date ? ['Expected dispatch: '.$order->expected_dispatch_date->format('d M Y')] : [])
            ->implode("\n");

        $digits = preg_replace('/\D/', '', (string) $order->customer->phone);
        $phone = strlen($digits) === 10 ? '91'.$digits : (strlen($digits) === 12 && str_starts_with($digits, '91') ? $digits : '');

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }
}
