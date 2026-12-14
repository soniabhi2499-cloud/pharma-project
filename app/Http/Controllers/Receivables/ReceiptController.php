<?php

namespace App\Http\Controllers\Receivables;

use App\Enums\PaymentMode;
use App\Enums\ReceiptStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Services\Receivables\ReceiptService;
use App\Support\WorkspaceRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function __construct(private ReceiptService $receipts) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'active', 'reversed', 'advance'])],
            'mode' => ['nullable', Rule::enum(PaymentMode::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $filters['status'] ??= 'all';

        $base = Receipt::query()
            ->when($filters['mode'] ?? null, fn ($q, $m) => $q->where('mode', $m))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('receipt_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('receipt_date', '<=', $d))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('receipt_number', 'like', "%{$term}%")
                ->orWhere('reference', 'like', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->where('firm_name', 'like', "%{$term}%"))));

        $list = match ($filters['status']) {
            'active' => (clone $base)->active(),
            'reversed' => (clone $base)->where('status', ReceiptStatus::Reversed->value),
            'advance' => (clone $base)->active()->where('unallocated_amount', '>', 0),
            default => clone $base,
        };

        return view('receipts.index', [
            'receipts' => $list->with('customer:id,firm_name')->orderByDesc('receipt_date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'collected' => (string) (clone $base)->active()->sum('amount'),
            'advance' => (string) (clone $base)->active()->sum('unallocated_amount'),
            'customers' => Customer::orderBy('firm_name')->pluck('firm_name', 'id'),
            'modes' => PaymentMode::options(),
        ]);
    }

    /** Pick the customer first (?customer=); then amount, mode and allocation to their open invoices. */
    public function create(Request $request): View
    {
        $customer = $request->filled('customer') ? Customer::findOrFail($request->integer('customer')) : null;

        return view('receipts.create', [
            'customer' => $customer,
            'customers' => Customer::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $customer?->id))
                ->orderBy('firm_name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->firm_name.($c->city ? ' · '.$c->city : '')])->all(),
            'invoices' => $customer ? $this->openInvoices($customer->id) : collect(),
            'modes' => PaymentMode::options(),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', WorkspaceRules::exists('customers')],
            'receipt_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
            'mode' => ['required', Rule::enum(PaymentMode::class)],
            'reference' => [Rule::requiredIf(fn () => PaymentMode::tryFrom((string) $request->input('mode'))?->needsReference()), 'nullable', 'string', 'max:100'],
            'instrument_date' => ['nullable', 'date'],
            'bank' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allocations' => ['nullable', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'receipt_date.before_or_equal' => 'The receipt date cannot be in the future.',
            'reference.required' => 'Enter the cheque number or UTR.',
        ]);

        $allocations = $data['allocations'] ?? [];
        $key = $data['idempotency_key'] ?? null;
        unset($data['allocations'], $data['idempotency_key']);

        [$receipt, $created] = $this->receipts->record($request->user(), $data, $allocations, $key);

        return redirect()->route('receipts.show', $receipt)->with($created ? 'success' : 'status', $created
            ? "Receipt {$receipt->receipt_number} recorded.".((float) $receipt->unallocated_amount > 0 ? ' '.\App\Support\Money::inr($receipt->unallocated_amount).' is kept as an advance.' : '')
            : "This receipt was already saved as {$receipt->receipt_number}; it was not recorded twice.");
    }

    public function show(Receipt $receipt): View
    {
        $receipt->load(['customer', 'user:id,name', 'allocations.invoice', 'allocations.user:id,name']);

        return view('receipts.show', [
            'receipt' => $receipt,
            'openInvoices' => $receipt->isActive() && (float) $receipt->unallocated_amount > 0 ? $this->openInvoices($receipt->customer_id) : collect(),
        ]);
    }

    public function allocate(Request $request, Receipt $receipt): RedirectResponse
    {
        $data = $request->validate([
            'allocations' => ['required', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'lock_version' => ['required', 'integer'],
        ]);

        $receipt = $this->receipts->allocate($receipt, $request->user(), $data['allocations'], (int) $data['lock_version']);

        return redirect()->route('receipts.show', $receipt)->with('success', 'Advance applied to the invoices.');
    }

    public function reverse(Request $request, Receipt $receipt): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'lock_version' => ['required', 'integer'],
        ], ['reason.required' => 'Give a reason, e.g. cheque bounced or entered twice.']);

        $this->receipts->reverse($receipt, $data['reason'], (int) $data['lock_version']);

        return redirect()->route('receipts.show', $receipt)->with('success', 'Receipt reversed. The invoices it paid are open again.');
    }

    /** The customer's unpaid invoices, oldest due first (the order to allocate in). */
    private function openInvoices(int $customerId)
    {
        return Invoice::outstanding()->where('customer_id', $customerId)->orderBy('due_date')->orderBy('invoice_date')->orderBy('id')->get();
    }
}
