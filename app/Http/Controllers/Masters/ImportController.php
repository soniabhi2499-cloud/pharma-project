<?php

namespace App\Http\Controllers\Masters;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Imports\Masters\MasterImporter;
use App\Imports\Masters\MasterSheets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportController extends Controller
{
    public function index(): View
    {
        return view('masters.import.index', ['sheets' => MasterSheets::all()]);
    }

    public function show(string $type): View
    {
        return view('masters.import.show', ['sheet' => MasterSheets::for($type)]);
    }

    public function template(string $type): BinaryFileResponse
    {
        $sheet = MasterSheets::for($type);

        return Excel::download(
            new ArrayExport(array_keys($sheet->columns()), [array_values(array_merge($sheet->columns(), $sheet->sample()))]),
            "{$sheet->key()}-import-template.xlsx",
        );
    }

    public function store(Request $request, string $type, MasterImporter $importer): RedirectResponse
    {
        $sheet = MasterSheets::for($type);

        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt'],
        ]);

        $result = $importer->run($sheet, $request->file('file'));

        if ($result->failed()) {
            return back()->with('importErrors', $result->errors)
                ->with('error', 'Nothing was imported. Fix the rows below and upload the file again.');
        }

        return redirect()->route($sheet->key().'.index')
            ->with('success', "{$sheet->label()} imported: {$result->created} added, {$result->updated} updated.");
    }
}
