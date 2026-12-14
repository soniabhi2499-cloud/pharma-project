<?php

namespace App\Http\Controllers\Reports;

use App\Exports\ReportExport;
use App\Http\Controllers\Controller;
use App\Services\Reports\CollectionsReport;
use App\Services\Reports\CoverageReport;
use App\Services\Reports\DcrReport;
use App\Services\Reports\ExpenseReport;
use App\Services\Reports\OrderDispatchReport;
use App\Services\Reports\Report;
use App\Services\Reports\SalesReport;
use App\Services\Reports\TargetReport;
use App\Support\Audit;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public const REPORTS = ['dcr', 'coverage', 'sales', 'order-dispatch', 'collections', 'targets', 'expenses'];

    private const CLASSES = [
        'dcr' => DcrReport::class,
        'coverage' => CoverageReport::class,
        'sales' => SalesReport::class,
        'order-dispatch' => OrderDispatchReport::class,
        'collections' => CollectionsReport::class,
        'targets' => TargetReport::class,
        'expenses' => ExpenseReport::class,
    ];

    public function index(Request $request): View
    {
        return view('reports.index', [
            'reports' => collect(self::CLASSES)->map(fn ($class) => app($class)),
            'period' => Period::fromRequest($request),
        ]);
    }

    public function show(Request $request, string $report): View
    {
        [$instance, $period, $filters] = $this->resolve($request, $report);

        return view('reports.show', [
            'key' => $report,
            'report' => $instance,
            'period' => $period,
            'filters' => $filters,
            'result' => $instance->build($period, $filters),
        ]);
    }

    public function export(Request $request, string $report): BinaryFileResponse
    {
        [$instance, $period, $filters] = $this->resolve($request, $report);
        $result = $instance->build($period, $filters);

        Audit::record('exported', null, null, ['report' => $report, 'from' => $period->fromDate(), 'to' => $period->toDate()] + $filters, $instance->title().' exported');

        return Excel::download(
            new ReportExport($instance->title(), $period->label(), $result),
            $report.'-'.$period->from->format('Ymd').'-'.$period->to->format('Ymd').'.xlsx',
        );
    }

    /** @return array{0: Report, 1: Period, 2: array<string, mixed>} */
    private function resolve(Request $request, string $report): array
    {
        /** @var Report $instance */
        $instance = app(self::CLASSES[$report]);
        $period = Period::fromRequest($request);
        $filters = array_filter($request->validate($instance->rules()), fn ($v) => $v !== null && $v !== '');

        return [$instance, $period, $filters];
    }
}
