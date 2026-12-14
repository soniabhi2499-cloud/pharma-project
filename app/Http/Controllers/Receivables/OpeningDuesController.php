<?php

namespace App\Http\Controllers\Receivables;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Imports\Receivables\OpeningDuesImporter;
use App\Models\Customer;
use App\Services\Fulfilment\InvoiceService;
use App\Support\WorkspaceRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Dues that existed before the CRM: entered one by one or imported from Excel, as opening invoices. */
class OpeningDuesController extends Controller
{
    public function create(Request $request): View
    {
        $customer = $request->filled('customer') ? Customer::findOrFail($request->integer('customer')) : null;

        return view('receivables.opening-create', [
            'customer' => $customer,
            'customers' => Customer::orderBy('firm_name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->firm_name.' ('.$c->code.')'])->all(),
        ]);
    }

    public function store(Request $request, InvoiceService $invoices): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', WorkspaceRules::exists('customers')],
            'invoice_number' => ['required', 'string', 'max:50'],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $invoice = $invoices->createOpening($request->user(), $data);

        if ($request->boolean('another')) {
            return redirect()->route('opening-dues.create', ['customer' => $invoice->customer_id])
                ->with('success', "Opening due {$invoice->invoice_number} recorded. Add the next one.");
        }

        return redirect()->route('invoices.show', $invoice)->with('success', "Opening due {$invoice->invoice_number} recorded.");
    }

    public function import(): View
    {
        return view('receivables.opening-import', ['columns' => OpeningDuesImporter::COLUMNS, 'required' => OpeningDuesImporter::REQUIRED]);
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new ArrayExport(array_keys(OpeningDuesImporter::COLUMNS), [
            ['CU-0001', 'GST/2025/1042', '15-02-2026', '18500.00', '', '30', 'Balance of old bill'],
        ]), 'opening-dues-template.xlsx');
    }

    public function storeImport(Request $request, OpeningDuesImporter $importer): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt']]);

        $result = $importer->run($request->user(), $request->file('file'));

        if ($result->failed()) {
            return back()->with('importErrors', $result->errors)
                ->with('error', 'Nothing was imported. Fix the rows below and upload the file again.');
        }

        return redirect()->route('ageing.index')->with('success', "{$result->created} opening dues imported.");
    }
}
