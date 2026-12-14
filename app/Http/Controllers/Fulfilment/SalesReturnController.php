<?php

namespace App\Http\Controllers\Fulfilment;

use App\Enums\DocumentStatus;
use App\Enums\ReturnReason;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\SalesReturn;
use App\Services\Fulfilment\ReturnService;
use App\Support\WorkspaceRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalesReturnController extends Controller
{
    public function __construct(private ReturnService $returns) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'active', 'cancelled', 'replacement'])],
            'q' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $filters['status'] ??= 'all';

        $query = SalesReturn::query()
            ->when(in_array($filters['status'], ['active', 'cancelled'], true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['status'] === 'replacement', fn ($q) => $q->where('status', DocumentStatus::Active->value)->where('replacement', true))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('return_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('return_date', '<=', $d))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('return_number', 'like', "%{$term}%")
                ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$term}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('firm_name', 'like', "%{$term}%"))));

        return view('returns.index', [
            'returns' => $query->with(['customer:id,firm_name', 'invoice:id,invoice_number', 'order:id,order_number'])->withCount('creditNotes')
                ->orderByDesc('return_date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'customers' => Customer::orderBy('firm_name')->pluck('firm_name', 'id'),
        ]);
    }

    /** Pick the original transaction first (?invoice= or ?order=), then the returned quantities. */
    public function create(Request $request): View
    {
        $invoice = $request->filled('invoice') ? Invoice::with(['customer', 'lines.orderLine'])->findOrFail($request->integer('invoice')) : null;
        $order = ! $invoice && $request->filled('order') ? Order::with(['customer', 'lines'])->findOrFail($request->integer('order')) : null;

        if (! $invoice && ! $order) {
            return view('returns.choose', [
                'invoices' => Invoice::active()->with('customer:id,firm_name')->orderByDesc('invoice_date')->limit(500)->get()
                    ->mapWithKeys(fn ($i) => [$i->id => $i->invoice_number.' · '.$i->customer->firm_name.' · '.$i->invoice_date->format('d M Y')])->all(),
                // Orders with goods dispatched (and so returnable).
                'orders' => Order::whereHas('lines', fn ($q) => $q->where('dispatched_qty', '>', 0)->orWhere('dispatched_free_qty', '>', 0))
                    ->with('customer:id,firm_name')->orderByDesc('order_date')->limit(500)->get()
                    ->mapWithKeys(fn ($o) => [$o->id => $o->order_number.' · '.$o->customer->firm_name.' · '.$o->order_date->format('d M Y')])->all(),
            ]);
        }

        return view('returns.create', ['invoice' => $invoice, 'order' => $order, 'reasons' => ReturnReason::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_id' => ['nullable', 'integer', WorkspaceRules::exists('invoices')],
            'order_id' => ['required_without:invoice_id', 'nullable', 'integer', WorkspaceRules::exists('orders')],
            'return_date' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', Rule::enum(ReturnReason::class)],
            'replacement' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', 'integer', 'min:0'],
            'lines.*.free_qty' => ['nullable', 'integer', 'min:0'],
        ], ['return_date.before_or_equal' => 'The return date cannot be in the future.']);

        $lines = $data['lines'];
        unset($data['lines']);
        $return = $this->returns->create($request->user(), $data, $lines);

        return redirect()->route('returns.show', $return)->with('success', "Return {$return->return_number} logged."
            .($return->replacement ? ' The replacement is pending dispatch on the order.' : ' Record the credit note once the company issues it.'));
    }

    public function show(SalesReturn $salesReturn): View
    {
        $salesReturn->load(['customer', 'invoice', 'order', 'user:id,name', 'lines', 'creditNotes']);

        return view('returns.show', ['return' => $salesReturn]);
    }

    public function cancel(Request $request, SalesReturn $salesReturn): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']],
            ['reason.required' => 'Give a reason for cancelling the return.']);

        $this->returns->cancel($salesReturn, $data['reason']);

        return redirect()->route('returns.show', $salesReturn)->with('success', 'Return cancelled.');
    }
}
