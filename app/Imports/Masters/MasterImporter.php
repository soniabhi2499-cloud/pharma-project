<?php

namespace App\Imports\Masters;

use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;

/**
 * All-or-nothing import: every row is validated first and nothing is saved if any row fails.
 * Rows whose code already exists update that record (blank cells keep the current value);
 * other rows create new records, with a code generated when the cell is blank.
 */
class MasterImporter
{
    public const MAX_ROWS = 2000;

    private const MAX_ERRORS = 100;

    public function run(MasterSheet $sheet, UploadedFile $file): ImportResult
    {
        $rows = Excel::toArray(new HeadingRowReader, $file)[0] ?? [];
        $rows = array_filter($rows, fn (array $row) => ! Cells::isBlankRow($row));

        if ($rows === []) {
            return new ImportResult(errors: ['The file has no data rows.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            return new ImportResult(errors: ['The file has '.count($rows).' rows; the limit is '.self::MAX_ROWS.' per import.']);
        }

        $missing = array_diff($sheet->requiredColumns(), array_keys(reset($rows)));
        if ($missing !== []) {
            return new ImportResult(errors: ['Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected columns.']);
        }

        $errors = [];
        $valid = [];
        $seenCodes = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2; // row 1 is the heading
            $prepared = $sheet->prepare($row);
            $code = $prepared['code'] ?? null;

            if ($code !== null && isset($seenCodes[$code])) {
                $errors[] = "Row {$line}: code {$code} also appears on row {$seenCodes[$code]}.";

                continue;
            }
            if ($code !== null) {
                $seenCodes[$code] = $line;
            }

            $existing = $sheet->find($code);
            $data = array_merge(
                $existing ? $sheet->existingData($existing) : $sheet->defaults(),
                array_filter($prepared, fn ($value) => $value !== null),
            );

            $validator = Validator::make($data, $sheet->rules($existing), $sheet->messages());
            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $errors[] = "Row {$line}: {$message}";
                }

                continue;
            }

            $valid[] = [$validator->validated(), $existing];
        }

        if ($errors !== []) {
            $total = count($errors);
            $errors = array_slice($errors, 0, self::MAX_ERRORS);
            if ($total > self::MAX_ERRORS) {
                $errors[] = '… and '.($total - self::MAX_ERRORS).' more.';
            }

            return new ImportResult(errors: $errors);
        }

        return DB::transaction(function () use ($sheet, $valid, $file) {
            $created = $updated = 0;
            foreach ($valid as [$data, $existing]) {
                $sheet->persist($data, $existing);
                $existing ? $updated++ : $created++;
            }

            Audit::record('imported', null, null, ['created' => $created, 'updated' => $updated],
                "{$sheet->label()} imported from {$file->getClientOriginalName()}");

            return new ImportResult($created, $updated);
        });
    }
}
