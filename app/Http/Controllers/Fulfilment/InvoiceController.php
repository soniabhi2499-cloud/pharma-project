<?php

namespace App\Http\Controllers\Fulfilment;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fulfilment\InvoiceRequest;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Services\Fulfilment\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public const FILTERS = ['all' => 'All', 'outstanding' => 'Outstanding', 'overdue' => 'Overdue', 'settled' => 'Settled', 'cancelled' => 'Cancelled'];

    public function __construct(private InvoiceService $invoices) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(self::FILTERS))],
            'q' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $filters['status'] ??= 'all';

        $base = Invoice::query()
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('invoice_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('invoice_date', '<=', $d))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('invoice_number', 'like', "%{$term}%")
                ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$term}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('firm_name', 'like', "%{$term}%"))));

        $list = match ($filters['status']) {
            'outstanding' => (clone $base)->outstanding(),
            'overdue' => (clone $base)->overdue(),
            'settled' => (clone $base)->active()->where('balance', '<=', 0),
            'cancelled' => (clone $base)->where('status', DocumentStatus::Cancelled->value),
            default => clone $base,
        };

        return view('invoices.index', [
            'invoices' => $list->with(['customer:id,firm_name', 'order:id,order_number'])
                ->orderByDesc('invoice_date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'summary' => [
                'billed' => (string) (clone $base)->active()->sum('total'),
                'outstanding' => (string) (clone $base)->outstanding()->sum('balance'),
                'overdue' => (string) (clone $base)->overdue()->sum('balance'),
            ],
            'customers' => Customer::orderBy('firm_name')->pluck('firm_name', 'id'),
        ]);
    }

    /** New invoice: against an order (?order=), a dispatch (?dispatch=) or directly for a customer (?customer=). */
    public function create(Request $request): View|RedirectResponse
    {
        $invoice = new Invoice(['invoice_date' => today(), 'round_off' => '0.00']);
        $order = null;
        $rows = [];

        if ($request->filled('dispatch')) {
            $dispatch = Dispatch::with('lines.orderLine')->findOrFail($request->integer('dispatch'));
            if (! $dispatch->isActive()) {
                return redirect()->route('dispatches.show', $dispatch)->with('error', 'This dispatch is reversed.');
            }
            $invoice->dispatch_id = $dispatch->id;
            $order = Order::findOrFail($dispatch->order_id);
            $rows = $dispatch->lines->map(fn ($dl) => $this->rowFor($dl->orderLine,
                min($dl->qty, $dl->orderLine->unbilledQty()), min($dl->free_qty, $dl->orderLine->unbilledFreeQty())))
                ->filter(fn ($row) => $row['qty'] > 0 || $row['free_qty'] > 0)->values()->all();
        } elseif ($request->filled('order')) {
            $order = Order::findOrFail($request->integer('order'));
            $rows = $order->lines()->get()
                ->map(fn (OrderLine $l) => $this->rowFor($l, $l->unbilledQty(), $l->unbilledFreeQty()))
                ->filter(fn ($row) => $row['qty'] > 0 || $row['free_qty'] > 0)->values()->all();
        }

        if ($order) {
            if ($order->isDraft()) {
                return redirect()->route('orders.show', $order)->with('error', 'Confirm the order before recording an invoice.');
            }
            if ($rows === []) {
                return redirect()->route('orders.show', $order)->with('error', 'Everything on this order is already billed.');
            }
            $invoice->order_id = $order->id;
            $invoice->customer_id = $order->customer_id;
            $order->load('customer');
        } elseif ($request->filled('customer')) {
            $invoice->customer_id = Customer::findOrFail($request->integer('customer'))->id;
        }

        $productIds = array_column($rows, 'product_id');
        $products = Product::query()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $productIds))->orderBy('name')->get();
        $customers = Customer::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $invoice->customer_id))->orderBy('firm_name')->get();

        return view('invoices.form', [
            'invoice' => $invoice,
            'order' => $order,
            'rows' => $rows,
            'products' => $products,
            'customerOptions' => $customers->mapWithKeys(fn ($c) => [$c->id => $c->firm_name.($c->city ? ' · '.$c->city : '')])->all(),
            'customerTypes' => $customers->mapWithKeys(fn ($c) => [$c->id => $c->type->value])->all(),
            'creditDays' => $customers->mapWithKeys(fn ($c) => [$c->id => $c->credit_days])->all(),
            'productData' => $products->mapWithKeys(fn (Product $p) => [$p->id => [
                'stockist_rate' => $p->stockist_rate, 'retailer_rate' => $p->retailer_rate,
                'mrp' => $p->mrp, 'gst' => $p->gstValue(), 'scheme' => $p->scheme,
            ]])->all(),
        ]);
    }

    public function store(InvoiceRequest $request): RedirectResponse
    {
        $invoice = $this->invoices->create($request->user(), $request->invoiceHeader(), $request->validated('lines'));

        return redirect()->route('invoices.show', $invoice)->with('success', "Invoice {$invoice->invoice_number} recorded.");
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['customer', 'order', 'dispatch', 'user:id,name', 'lines', 'allocations.receipt',
            'creditNotes' => fn ($q) => $q->orderBy('credit_date'), 'returns' => fn ($q) => $q->orderBy('return_date')]);

        return view('invoices.show', ['invoice' => $invoice]);
    }

    public function edit(Invoice $invoice): View|RedirectResponse
    {
        if (! $invoice->isActive()) {
            return redirect()->route('invoices.show', $invoice)->with('error', 'A cancelled invoice cannot be edited.');
        }

        return view('invoices.edit', ['invoice' => $invoice->load('customer')]);
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'invoice_number' => ['required', 'string', 'max:50'],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'],
            'credit_days' => ['required', 'integer', 'min:0', 'max:365'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'lock_version' => ['required', 'integer'],
        ], ['invoice_date.before_or_equal' => 'The invoice date cannot be in the future.']);

        $this->invoices->updateHeader($invoice, $data, (int) $data['lock_version']);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice details updated.');
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'lock_version' => ['required', 'integer'],
        ], ['reason.required' => 'Give a reason for cancelling the invoice.']);

        $this->invoices->cancel($invoice, $data['reason'], (int) $data['lock_version']);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice cancelled. Its quantity can be billed again.');
    }

    /** A form row prefilled from an order line at its booked price. */
    private function rowFor(OrderLine $line, int $qty, int $free): array
    {
        return [
            'order_line_id' => $line->id,
            'product_id' => $line->product_id,
            'qty' => $qty,
            'free_qty' => $free ?: null,
            'rate' => $line->rate,
            'discount_percent' => (float) $line->discount_percent ? $line->discount_percent : null,
            'note' => "{$line->product_name}: {$line->unbilledQty()} unbilled"
                .($line->unbilledFreeQty() ? " + {$line->unbilledFreeQty()} free" : '')
                ." · {$line->dispatched_qty} dispatched",
        ];
    }
}
