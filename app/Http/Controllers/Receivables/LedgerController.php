<?php

namespace App\Http\Controllers\Receivables;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Receivables\CustomerLedger;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LedgerController extends Controller
{
    public function __construct(private CustomerLedger $ledger) {}

    public function show(Request $request, Customer $customer): View
    {
        [$from, $to] = $this->period($request);

        return view('receivables.ledger', [
            'customer' => $customer,
            'from' => $from,
            'to' => $to,
            'ledger' => $this->ledger->build($customer, $from, $to),
            'position' => $this->ledger->position($customer),
        ]);
    }

    public function export(Request $request, Customer $customer): BinaryFileResponse
    {
        [$from, $to] = $this->period($request);
        $ledger = $this->ledger->build($customer, $from, $to);

        $rows = [[$from->format('d-m-Y'), 'Opening balance', '', '', '', '', (float) $ledger['opening']]];
        foreach ($ledger['entries'] as $e) {
            $rows[] = [$e['date']->format('d-m-Y'), $e['type'], $e['number'], $e['description'], (float) $e['debit'] ?: null, (float) $e['credit'] ?: null, (float) $e['balance']];
        }
        $rows[] = [$to->format('d-m-Y'), 'Closing balance', '', '', (float) $ledger['debits'], (float) $ledger['credits'], (float) $ledger['closing']];

        Audit::record('exported', $customer, null, ['from' => $from->toDateString(), 'to' => $to->toDateString()], "Ledger of {$customer->firm_name} exported");

        return Excel::download(new ArrayExport(['Date', 'Type', 'Number', 'Details', 'Debit (₹)', 'Credit (₹)', 'Balance (₹)'], $rows),
            'ledger-'.$customer->code.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.xlsx');
    }

    /** Defaults to the current financial year up to today. */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $today = today();
        $fyStart = Carbon::create($today->month >= 4 ? $today->year : $today->year - 1, 4, 1);

        return [
            isset($data['from']) ? Carbon::parse($data['from']) : $fyStart,
            isset($data['to']) ? Carbon::parse($data['to']) : $today,
        ];
    }
}
