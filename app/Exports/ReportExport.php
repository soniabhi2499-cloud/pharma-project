<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** A built report as a workbook: a "Summary" sheet, then one sheet per table with its totals row. */
class ReportExport implements WithMultipleSheets
{
    public function __construct(private string $title, private string $periodLabel, private array $report) {}

    public function sheets(): array
    {
        $summary = [['Period', $this->periodLabel], []];
        foreach ($this->report['summary'] as $item) {
            $summary[] = [$item['label'], self::plain($item['value'], 'text'), $item['hint'] ?? ''];
        }
        $sheets = [new SheetExport('Summary', [$this->title, ''], $summary)];

        $used = ['Summary' => true];
        foreach ($this->report['tables'] as $table) {
            $types = array_column($table['columns'], 1);
            $rows = array_map(fn ($row) => self::row($row, $types), $table['rows']);
            if (! empty($table['totals'])) {
                $rows[] = self::row($table['totals'], $types);
            }

            // Sheet names: at most 31 characters, unique, without the characters Excel refuses.
            $name = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $table['title']), 0, 28);
            for ($i = 2; isset($used[$name]); $i++) {
                $name = mb_substr($name, 0, 26).' '.$i;
            }
            $used[$name] = true;

            $headings = array_map(fn ($c) => $c[1] === 'money' ? $c[0].' (₹)' : ($c[1] === 'pct' ? $c[0].' (%)' : $c[0]), $table['columns']);
            $sheets[] = new SheetExport($name, $headings, $rows);
        }

        return $sheets;
    }

    private static function row(array $row, array $types): array
    {
        return array_map(fn ($cell, $i) => self::plain($cell, $types[$i] ?? 'text'), $row, array_keys($row));
    }

    private static function plain(mixed $cell, string $type): mixed
    {
        if (is_array($cell)) {
            $cell = $cell['text'] ?? '';
        }
        if ($cell === null || $cell === '') {
            return '';
        }

        return match ($type) {
            'money', 'pct' => is_numeric($cell) ? (float) $cell : $cell,
            'int' => is_numeric($cell) ? (int) $cell : $cell,
            'date' => $cell instanceof Carbon ? $cell->format('d-m-Y') : $cell,
            default => $cell instanceof Carbon ? $cell->format('d-m-Y') : $cell,
        };
    }
}
