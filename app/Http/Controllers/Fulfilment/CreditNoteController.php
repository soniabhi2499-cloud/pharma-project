<?php

namespace App\Http\Controllers\Fulfilment;

use App\Enums\CreditNoteStatus;
use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\SalesReturn;
use App\Services\Fulfilment\CreditNoteService;
use App\Support\WorkspaceRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CreditNoteController extends Controller
{
    public function __construct(private CreditNoteService $notes) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_merge(['all'], array_keys(CreditNoteStatus::options())))],
            'q' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer'],
        ]);
        $filters['status'] ??= 'all';

        $query = CreditNote::query()
            ->when($filters['status'] !== 'all', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['customer_id'] ?? null, fn ($q, $id) => $q->where('customer_id', $id))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('credit_note_number', 'like', "%{$term}%")
                ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$term}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('firm_name', 'like', "%{$term}%"))));

        return view('credit-notes.index', [
            'notes' => (clone $query)->with(['customer:id,firm_name', 'invoice:id,invoice_number', 'salesReturn:id,return_number'])
                ->orderByDesc('credit_date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'pendingCount' => CreditNote::where('status', CreditNoteStatus::Pending->value)->count(),
            'customers' => Customer::orderBy('firm_name')->pluck('firm_name', 'id'),
        ]);
    }

    /** ?invoice= or ?return= prefill the form. */
    public function create(Request $request): View
    {
        $return = $request->filled('return') ? SalesReturn::findOrFail($request->integer('return')) : null;
        $invoiceId = $request->integer('invoice') ?: $return?->invoice_id;
        $invoice = $invoiceId ? Invoice::with('customer')->findOrFail($invoiceId) : null;

        $invoices = Invoice::query()
            ->where(fn ($q) => $q->outstanding()->when($return, fn ($q) => $q->where('customer_id', $return->customer_id)))
            ->when($invoice, fn ($q) => $q->orWhere('id', $invoice->id))
            ->with('customer:id,firm_name')->orderByDesc('invoice_date')->limit(500)->get();

        return view('credit-notes.create', [
            'invoice' => $invoice,
            'return' => $return,
            'invoiceOptions' => $invoices->mapWithKeys(fn ($i) => [$i->id => $i->invoice_number.' · '.$i->customer->firm_name.' · balance ₹'.$i->balance])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'credit_note_number' => ['required', 'string', 'max:50'],
            'invoice_id' => ['required', 'integer', WorkspaceRules::exists('invoices')],
            'sales_return_id' => ['nullable', 'integer', WorkspaceRules::exists('sales_returns')],
            'credit_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], ['credit_date.before_or_equal' => 'The credit note date cannot be in the future.']);

        $note = $this->notes->create($request->user(), $data);

        return redirect()->route('credit-notes.show', $note)->with('success', "Credit note {$note->credit_note_number} recorded. It reduces the invoice balance once confirmed.");
    }

    public function show(CreditNote $creditNote): View
    {
        $creditNote->load(['customer', 'invoice', 'salesReturn', 'user:id,name', 'confirmer:id,name']);

        return view('credit-notes.show', ['note' => $creditNote]);
    }

    public function confirm(Request $request, CreditNote $creditNote): RedirectResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer']]);
        $this->notes->confirm($creditNote, $request->user(), (int) $data['lock_version']);

        return redirect()->route('credit-notes.show', $creditNote)->with('success', 'Credit note confirmed. The invoice balance is reduced.');
    }

    public function cancel(Request $request, CreditNote $creditNote): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'lock_version' => ['required', 'integer'],
        ], ['reason.required' => 'Give a reason for cancelling the credit note.']);

        $this->notes->cancel($creditNote, $data['reason'], (int) $data['lock_version']);

        return redirect()->route('credit-notes.show', $creditNote)->with('success', 'Credit note cancelled.');
    }
}
