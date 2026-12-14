<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithTitle;

class SheetExport extends ArrayExport implements WithTitle
{
    public function __construct(private string $sheetTitle, array $headings, array $rows)
    {
        parent::__construct($headings, $rows);
    }

    public function title(): string
    {
        return $this->sheetTitle;
    }
}
