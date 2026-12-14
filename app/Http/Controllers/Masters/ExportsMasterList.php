<?php

namespace App\Http\Controllers\Masters;

use App\Exports\ArrayExport;
use App\Imports\Masters\MasterSheet;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait ExportsMasterList
{
    /** Downloads the filtered list in the import layout, so it can be edited and imported back. */
    protected function exportList(MasterSheet $sheet, Builder $query): BinaryFileResponse
    {
        $rows = $query->get()->map(fn ($model) => $sheet->exportRow($model))->all();

        Audit::record('exported', null, null, ['rows' => count($rows)], "{$sheet->label()} list exported");

        return Excel::download(
            new ArrayExport(array_keys($sheet->columns()), $rows),
            $sheet->key().'-'.now()->format('Y-m-d').'.xlsx',
        );
    }
}
