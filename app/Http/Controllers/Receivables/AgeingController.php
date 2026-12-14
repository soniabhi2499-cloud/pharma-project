<?php

namespace App\Http\Controllers\Receivables;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Territory;
use App\Services\Receivables\Ageing;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AgeingController extends Controller
{
    public function __construct(private Ageing $ageing) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return view('receivables.ageing', [
            'filters' => $filters,
            'report' => $this->ageing->summary($filters['as_of'], $filters['customer_id'], $filters['territory_id']),
            'customers' => Customer::orderBy('firm_name')->pluck('firm_name', 'id'),
            'territories' => Territory::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->filters($request);
        $report = $this->ageing->summary($filters['as_of'], $filters['customer_id'], $filters['territory_id']);
        $asOf = $filters['as_of'];

        if ($filters['view'] === 'invoices') {
            $headings = ['Customer code', 'Customer', 'Invoice', 'Invoice date', 'Due date', 'Invoice total (₹)', 'Balance (₹)', 'Days overdue', 'Band'];
            $rows = $report['invoices']->map(fn ($r) => [
                $r->invoice->customer->code, $r->invoice->customer->firm_name, $r->invoice->invoice_number,
                $r->invoice->invoice_date->format('d-m-Y'), $r->invoice->due_date->format('d-m-Y'),
                (float) $r->invoice->total, (float) $r->balance, $r->overdue_days, Ageing::BANDS[$r->band],
            ])->all();
        } else {
            $headings = array_merge(['Customer code', 'Customer', 'Invoices', 'Outstanding (₹)'], array_map(fn ($b) => $b.' (₹)', array_values(Ageing::BANDS)), ['Overdue (₹)', 'Advance (₹)', 'Net (₹)']);
            $rows = $report['customers']->map(fn ($c) => array_merge(
                [$c['customer']->code, $c['customer']->firm_name, $c['invoices'], (float) $c['outstanding']],
                array_map(fn ($band) => (float) $c[$band], array_keys(Ageing::BANDS)),
                [(float) $c['overdue'], (float) $c['advance'], (float) $c['net']],
            ))->all();
            $t = $report['totals'];
            $rows[] = array_merge(['', 'Total', '', (float) $t['outstanding']], array_map(fn ($band) => (float) $t[$band], array_keys(Ageing::BANDS)), [(float) $t['overdue'], (float) $t['advance'], (float) $t['net']]);
        }

        Audit::record('exported', null, null, ['as_of' => $asOf->toDateString(), 'view' => $filters['view']], 'Outstanding & ageing exported');

        return Excel::download(new ArrayExport($headings, $rows), 'outstanding-ageing-'.$asOf->format('Ymd').'-'.$filters['view'].'.xlsx');
    }

    /** @return array{as_of: Carbon, customer_id: ?int, territory_id: ?int, view: string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'as_of' => ['nullable', 'date', 'before_or_equal:today'],
            'customer_id' => ['nullable', 'integer'],
            'territory_id' => ['nullable', 'integer'],
            'view' => ['nullable', 'in:customers,invoices'],
        ], ['as_of.before_or_equal' => 'The as-of date cannot be in the future.']);

        return [
            'as_of' => isset($data['as_of']) ? Carbon::parse($data['as_of']) : today(),
            'customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            'territory_id' => isset($data['territory_id']) ? (int) $data['territory_id'] : null,
            'view' => $data['view'] ?? 'customers',
        ];
    }
}
